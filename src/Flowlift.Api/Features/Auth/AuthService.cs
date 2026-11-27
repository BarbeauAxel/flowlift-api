using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Data;
using Flowlift.Api.Data.Seed;
using Flowlift.Api.Features.Auth.Google;
using Flowlift.Api.Features.Users;
using Microsoft.AspNetCore.Identity;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Options;

namespace Flowlift.Api.Features.Auth;

public sealed partial class AuthService(
    FlowliftDbContext db,
    TokenService tokens,
    IPasswordHasher<User> passwordHasher,
    IGoogleTokenValidator googleValidator,
    IOptions<JwtOptions> jwtOptions,
    TimeProvider time,
    ILogger<AuthService> logger)
{
    private const int FriendCodeAttempts = 5;

    // Noms des index uniques de la table users (voir docs/sql/initial.sql).
    private const string EmailIndex = "ix_users_email";
    public const string UsernameIndex = "ix_users_username_lower";
    private const string FriendCodeIndex = "ix_users_friend_code";

    /// <summary>Hash de référence vérifié quand l'utilisateur n'existe pas, pour un temps de réponse comparable.</summary>
    private static string? s_dummyPasswordHash;

    public async Task<AuthResponse> RegisterAsync(RegisterRequest request, CancellationToken cancellationToken)
    {
        var email = AuthRules.NormalizeEmail(request.Email);
        if (await IsEmailTakenAsync(email, cancellationToken))
        {
            throw EmailTaken();
        }

        await EnsureUsernameAvailableAsync(request.Username, cancellationToken);

        var user = new User { Email = email, Username = request.Username };
        user.PasswordHash = passwordHasher.HashPassword(user, request.Password);
        return await CreateUserAsync(user, cancellationToken);
    }

    public async Task<bool> IsUsernameAvailableAsync(string username, CancellationToken cancellationToken) =>
        !await db.Users.AnyAsync(user => user.Username.ToLower() == username.ToLower(), cancellationToken);

    public async Task<AuthResponse> LoginAsync(LoginRequest request, CancellationToken cancellationToken)
    {
        var email = AuthRules.NormalizeEmail(request.Email);
        var user = await db.Users
            .Include(candidate => candidate.Roles)
            .SingleOrDefaultAsync(candidate => candidate.Email == email, cancellationToken);

        if (user is null)
        {
            // E-mail inconnu : même coût qu'une vraie vérification.
            passwordHasher.VerifyHashedPassword(new User(), DummyPasswordHash(), request.Password);
            throw InvalidCredentials();
        }

        if (!VerifyPassword(user, request.Password))
        {
            throw InvalidCredentials();
        }

        return await IssueTokensAsync(user, cancellationToken);
    }

    /// <summary>
    /// Rotation : le token présenté est révoqué et remplacé. Un token déjà remplacé qui revient signale un vol :
    /// tous les refresh tokens actifs de l'utilisateur sont révoqués. Exception : s'il a été remplacé il y a
    /// moins de Jwt:RefreshReuseGraceSeconds, c'est un refresh concurrent de l'appli → 409, rien n'est révoqué.
    /// </summary>
    public async Task<AuthResponse> RefreshAsync(RefreshRequest request, CancellationToken cancellationToken)
    {
        var token = await FindRefreshTokenAsync(request.RefreshToken, includeUser: true, cancellationToken);
        var now = time.GetUtcNow();

        if (token is null)
        {
            throw InvalidRefreshToken();
        }

        if (token.RevokedAt is not null)
        {
            if (token.ReplacedByTokenId is not null)
            {
                if (IsWithinReuseGrace(token, now))
                {
                    throw RefreshInProgress();
                }

                await RevokeAllAsync(token.UserId, cancellationToken);
                LogTokenReused(token.UserId);
                throw TokenReused();
            }

            throw InvalidRefreshToken(); // révoqué par une déconnexion ou une détection de vol
        }

        if (token.ExpiresAt <= now)
        {
            throw InvalidRefreshToken();
        }

        await using var transaction = await db.Database.BeginTransactionAsync(cancellationToken);
        var (replacement, value) = tokens.CreateRefreshToken(token.UserId);
        db.RefreshTokens.Add(replacement);
        await db.SaveChangesAsync(cancellationToken);

        // Révocation conditionnelle : si deux requêtes présentent le même token en même temps,
        // une seule gagne ; l'autre reçoit 409 refresh_in_progress (le token vient d'être remplacé).
        var revoked = await db.RefreshTokens
            .Where(candidate => candidate.Id == token.Id && candidate.RevokedAt == null)
            .ExecuteUpdateAsync(setters => setters
                .SetProperty(candidate => candidate.RevokedAt, now)
                .SetProperty(candidate => candidate.ReplacedByTokenId, replacement.Id)
                .SetProperty(candidate => candidate.UpdatedAt, now), cancellationToken);

        if (revoked == 0)
        {
            await transaction.RollbackAsync(cancellationToken);
            throw RefreshInProgress();
        }

        await transaction.CommitAsync(cancellationToken);
        return BuildResponse(token.User, value, replacement.ExpiresAt);
    }

    /// <summary>Révoque le token s'il est actif. Toujours silencieux pour le client (204).</summary>
    public async Task LogoutAsync(RefreshRequest request, CancellationToken cancellationToken)
    {
        var token = await FindRefreshTokenAsync(request.RefreshToken, includeUser: false, cancellationToken);
        if (token is null)
        {
            return;
        }

        if (token.RevokedAt is null)
        {
            token.RevokedAt = time.GetUtcNow();
            await db.SaveChangesAsync(cancellationToken);
        }
        else if (token.ReplacedByTokenId is { } replacementId)
        {
            if (IsWithinReuseGrace(token, time.GetUtcNow()))
            {
                // Déconnexion pendant un refresh concurrent : c'est le remplaçant qui est en usage.
                await RevokeAsync(replacementId, cancellationToken);
            }
            else
            {
                await RevokeAllAsync(token.UserId, cancellationToken);
                LogTokenReused(token.UserId);
            }
        }
    }

    public async Task<AuthResponse> GoogleAsync(GoogleLoginRequest request, CancellationToken cancellationToken)
    {
        var identity = await googleValidator.ValidateAsync(request.IdToken, cancellationToken)
            ?? throw new UnauthorizedException("Connexion Google impossible : jeton invalide ou expiré.", AuthErrorCodes.InvalidGoogleToken);

        // 1. Compte déjà lié à ce compte Google.
        var linked = await db.Users
            .Include(user => user.Roles)
            .SingleOrDefaultAsync(user => user.GoogleId == identity.Subject, cancellationToken);
        if (linked is not null)
        {
            return await IssueTokensAsync(linked, cancellationToken);
        }

        // 2. Compte existant avec cet e-mail : liaison uniquement si Google certifie l'e-mail (4. sinon refus).
        var email = AuthRules.NormalizeEmail(identity.Email);
        var existing = await db.Users
            .Include(user => user.Roles)
            .SingleOrDefaultAsync(user => user.Email == email, cancellationToken);
        if (existing is not null)
        {
            if (!identity.EmailVerified || existing.GoogleId is not null)
            {
                throw EmailTaken();
            }

            existing.GoogleId = identity.Subject;
            LogGoogleLinked(existing.Id);
            return await IssueTokensAsync(existing, cancellationToken);
        }

        // 3. Nouveau compte sans mot de passe : le pseudo est choisi dans l'appli puis renvoyé.
        if (request.Username is null)
        {
            throw new BadRequestException("Choisissez un pseudo pour terminer l'inscription.", AuthErrorCodes.UsernameRequired);
        }

        await EnsureUsernameAvailableAsync(request.Username, cancellationToken);
        var created = new User { Email = email, Username = request.Username, GoogleId = identity.Subject };
        return await CreateUserAsync(created, cancellationToken);
    }

    /// <summary>
    /// Enregistre l'utilisateur avec le rôle « user », un code ami et un premier refresh token, en un seul
    /// SaveChanges. Nouvel essai si le code ami tiré existe déjà ; un e-mail ou un pseudo pris entre-temps
    /// (inscriptions simultanées) donne le même 409 que la vérification préalable.
    /// </summary>
    private async Task<AuthResponse> CreateUserAsync(User user, CancellationToken cancellationToken)
    {
        user.Roles.Add(await db.Roles.SingleAsync(role => role.Id == SeedData.Roles.User, cancellationToken));
        db.Users.Add(user);
        var (refreshToken, value) = tokens.CreateRefreshToken(user.Id);
        db.RefreshTokens.Add(refreshToken);

        for (var attempt = 1; ; attempt++)
        {
            user.FriendCode = FriendCode.Generate();
            try
            {
                await db.SaveChangesAsync(cancellationToken);
                return BuildResponse(user, value, refreshToken.ExpiresAt);
            }
            catch (DbUpdateException exception) when (exception.UniqueViolationConstraint() is { } constraint)
            {
                switch (constraint)
                {
                    case FriendCodeIndex when attempt < FriendCodeAttempts:
                        LogFriendCodeCollision(attempt);
                        continue;
                    case EmailIndex:
                        throw EmailTaken();
                    case UsernameIndex:
                        throw UsernameTaken();
                    default:
                        throw;
                }
            }
        }
    }

    /// <summary>
    /// Vérifie le mot de passe (false pour un compte sans mot de passe, avec le même coût) et met à jour le
    /// hash si l'algorithme est périmé (enregistré au prochain SaveChanges).
    /// </summary>
    public bool VerifyPassword(User user, string? password)
    {
        if (string.IsNullOrEmpty(password))
        {
            return false;
        }

        if (user.PasswordHash is null)
        {
            passwordHasher.VerifyHashedPassword(user, DummyPasswordHash(), password);
            return false;
        }

        var result = passwordHasher.VerifyHashedPassword(user, user.PasswordHash, password);
        if (result == PasswordVerificationResult.SuccessRehashNeeded)
        {
            user.PasswordHash = passwordHasher.HashPassword(user, password);
        }

        return result != PasswordVerificationResult.Failed;
    }

    /// <summary>
    /// Ajoute un refresh token, enregistre (avec les changements en attente) et construit la réponse.
    /// <paramref name="user"/> doit avoir ses rôles chargés.
    /// </summary>
    public async Task<AuthResponse> IssueTokensAsync(User user, CancellationToken cancellationToken)
    {
        var (refreshToken, value) = tokens.CreateRefreshToken(user.Id);
        db.RefreshTokens.Add(refreshToken);
        await db.SaveChangesAsync(cancellationToken);
        return BuildResponse(user, value, refreshToken.ExpiresAt);
    }

    private AuthResponse BuildResponse(User user, string refreshToken, DateTimeOffset refreshTokenExpiresAt)
    {
        var (accessToken, accessTokenExpiresAt) = tokens.CreateAccessToken(user);
        return new AuthResponse(
            accessToken,
            accessTokenExpiresAt,
            refreshToken,
            refreshTokenExpiresAt,
            new AuthUserResponse(user.Id, user.Username, user.Email));
    }

    private Task<RefreshToken?> FindRefreshTokenAsync(string value, bool includeUser, CancellationToken cancellationToken)
    {
        var hash = TokenService.Hash(value);
        var query = includeUser
            ? db.RefreshTokens.Include(token => token.User).ThenInclude(user => user.Roles)
            : db.RefreshTokens.AsQueryable();
        return query.SingleOrDefaultAsync(token => token.TokenHash == hash, cancellationToken);
    }

    /// <summary>Révoque tous les refresh tokens actifs de l'utilisateur (ExecuteUpdate, sans SaveChanges).</summary>
    public Task<int> RevokeAllAsync(Guid userId, CancellationToken cancellationToken)
    {
        var now = time.GetUtcNow();
        return db.RefreshTokens
            .Where(token => token.UserId == userId && token.RevokedAt == null)
            .ExecuteUpdateAsync(setters => setters
                .SetProperty(token => token.RevokedAt, now)
                .SetProperty(token => token.UpdatedAt, now), cancellationToken);
    }

    private Task<int> RevokeAsync(Guid tokenId, CancellationToken cancellationToken)
    {
        var now = time.GetUtcNow();
        return db.RefreshTokens
            .Where(token => token.Id == tokenId && token.RevokedAt == null)
            .ExecuteUpdateAsync(setters => setters
                .SetProperty(token => token.RevokedAt, now)
                .SetProperty(token => token.UpdatedAt, now), cancellationToken);
    }

    private bool IsWithinReuseGrace(RefreshToken token, DateTimeOffset now) =>
        token.RevokedAt is { } revokedAt
        && now - revokedAt < TimeSpan.FromSeconds(jwtOptions.Value.RefreshReuseGraceSeconds);

    private Task<bool> IsEmailTakenAsync(string email, CancellationToken cancellationToken) =>
        db.Users.AnyAsync(user => user.Email == email, cancellationToken);

    private async Task EnsureUsernameAvailableAsync(string username, CancellationToken cancellationToken)
    {
        if (!await IsUsernameAvailableAsync(username, cancellationToken))
        {
            throw UsernameTaken();
        }
    }

    private string DummyPasswordHash() =>
        s_dummyPasswordHash ??= passwordHasher.HashPassword(new User(), Guid.NewGuid().ToString());

    private static ConflictException EmailTaken() =>
        new("Un compte existe déjà avec cet e-mail.", AuthErrorCodes.EmailTaken);

    public static ConflictException UsernameTaken() =>
        new("Ce pseudo est déjà pris.", AuthErrorCodes.UsernameTaken);

    public static UnauthorizedException InvalidCredentials() =>
        new("E-mail ou mot de passe incorrect.", AuthErrorCodes.InvalidCredentials);

    private static UnauthorizedException InvalidRefreshToken() =>
        new("Session expirée : reconnectez-vous.", AuthErrorCodes.InvalidRefreshToken);

    private static ConflictException RefreshInProgress() =>
        new("Session en cours de renouvellement : réessayez avec le nouveau refresh token.", AuthErrorCodes.RefreshInProgress);

    private static UnauthorizedException TokenReused() =>
        new("Session révoquée par sécurité : reconnectez-vous.", AuthErrorCodes.TokenReused);

    [LoggerMessage(Level = LogLevel.Warning, Message = "Refresh token réutilisé pour l'utilisateur {UserId} : toutes ses sessions sont révoquées")]
    private partial void LogTokenReused(Guid userId);

    [LoggerMessage(Level = LogLevel.Information, Message = "Compte {UserId} lié à un compte Google")]
    private partial void LogGoogleLinked(Guid userId);

    [LoggerMessage(Level = LogLevel.Warning, Message = "Collision de code ami (essai {Attempt}), nouveau tirage")]
    private partial void LogFriendCodeCollision(int attempt);
}
