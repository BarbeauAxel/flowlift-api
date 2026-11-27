using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;
using Npgsql;

namespace Flowlift.Tests.Data;

/// <summary>
/// Fabriques de données valides et uniques : les tests partagent une même base, sans nettoyage.
/// </summary>
internal static class TestData
{
    public static string Unique() => Guid.NewGuid().ToString("N")[..10];

    public static User User(string? username = null, string? email = null)
    {
        var suffix = Unique();
        return new User
        {
            Username = username ?? $"user_{suffix}",
            Email = email ?? $"{suffix}@example.com",
            PasswordHash = "hash",
            FriendCode = Unique().ToUpperInvariant(),
        };
    }

    public static Exercise Exercise(Guid? createdBy = null, bool isPublic = false) => new()
    {
        Label = $"Exercice {Unique()}",
        Difficulty = 2,
        IsPublic = isPublic,
        CreatedByUserId = createdBy,
    };

    public static WorkoutSession Session(Guid userId, DateTimeOffset startedAt) => new()
    {
        UserId = userId,
        Name = "Séance libre",
        StartedAt = startedAt,
    };

    /// <summary>Vérifie que SaveChanges échoue sur la contrainte PostgreSQL attendue.</summary>
    public static async Task<PostgresException> AssertViolatesAsync(DbContext db, string sqlState, string constraintName)
    {
        var exception = await Assert.ThrowsAsync<DbUpdateException>(() => db.SaveChangesAsync());
        var postgres = Assert.IsType<PostgresException>(exception.InnerException);
        Assert.Equal(sqlState, postgres.SqlState);
        Assert.Equal(constraintName, postgres.ConstraintName);
        return postgres;
    }
}
