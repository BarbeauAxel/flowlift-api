using Flowlift.Api.Common.Auth;
using Flowlift.Api.Common.Endpoints;
using Flowlift.Api.Common.Errors;
using Flowlift.Api.Common.Validation;
using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using FluentValidation;
using Microsoft.AspNetCore.Http.HttpResults;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Features.Tags;

public sealed record TagResponse(Guid Id, string Label, TagType Type, bool IsGlobal);

public sealed record TagListQuery(TagType? Type);

/// <param name="IsGlobal">Libellé global : permission « tags.manage_global » exigée (sinon 403).</param>
public sealed record CreateTagRequest(string Label, TagType? Type, bool IsGlobal = false);

public sealed record UpdateTagRequest(string? Label, TagType? Type);

public sealed record BlockingExercise(Guid Id, string Label);

public sealed class TagService(FlowliftDbContext db, ICurrentUser currentUser)
{
    private const string UniqueIndex = "ix_tags_created_by_user_id_label_lower";

    /// <summary>Globaux et les miens, par type (Muscle, Equipment, Other) puis par libellé.</summary>
    public async Task<List<TagResponse>> ListAsync(TagListQuery query, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var tags = db.Tags.AsNoTracking().VisibleTo(me);
        if (query.Type is { } type)
        {
            tags = tags.Where(tag => tag.Type == type);
        }

        return await tags
            // Le type est stocké en texte : ordre de l'énumération et non alphabétique.
            .OrderBy(tag => tag.Type == TagType.Muscle ? 0 : tag.Type == TagType.Equipment ? 1 : 2)
            .ThenBy(tag => tag.Label)
            .Select(tag => new TagResponse(tag.Id, tag.Label, tag.Type, tag.CreatedByUserId == null))
            .ToListAsync(cancellationToken);
    }

    public async Task<TagResponse> CreateAsync(CreateTagRequest request, CancellationToken cancellationToken)
    {
        if (request.IsGlobal && !await CanManageGlobalAsync(cancellationToken))
        {
            throw new ForbiddenException("Seul un administrateur peut créer un libellé global.", "global_forbidden");
        }

        var owner = request.IsGlobal ? (Guid?)null : currentUser.Id;
        var label = request.Label.Trim();
        await EnsureAvailableAsync(label, owner, exceptId: null, cancellationToken);

        var tag = new Tag { Label = label, Type = request.Type!.Value, CreatedByUserId = owner };
        db.Tags.Add(tag);
        await SaveAsync(cancellationToken);
        return ToResponse(tag);
    }

    public async Task<TagResponse> UpdateAsync(Guid id, UpdateTagRequest request, CancellationToken cancellationToken)
    {
        var tag = await FindEditableAsync(id, cancellationToken);
        if (request.Label is not null)
        {
            var label = request.Label.Trim();
            await EnsureAvailableAsync(label, tag.CreatedByUserId, exceptId: tag.Id, cancellationToken);
            tag.Label = label;
        }

        if (request.Type is { } type)
        {
            tag.Type = type;
        }

        await SaveAsync(cancellationToken);
        return ToResponse(tag);
    }

    /// <summary>
    /// Retire le libellé des exercices, programmes et séances (cascade sur les tables de liaison), sauf s'il est
    /// le dernier libellé d'un exercice : 409 avec la liste des exercices concernés que je peux voir, et le seul
    /// NOMBRE des exercices privés des autres (otherPrivateCount), jamais leur nom.
    /// </summary>
    public async Task DeleteAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var tag = await FindEditableAsync(id, cancellationToken);

        var blockingExercises = db.Exercises
            .Where(exercise => exercise.Tags.Any(candidate => candidate.Id == tag.Id) && exercise.Tags.Count == 1);
        var visible = await blockingExercises
            .VisibleTo(me)
            .OrderBy(exercise => exercise.Label)
            .Select(exercise => new BlockingExercise(exercise.Id, exercise.Label))
            .ToListAsync(cancellationToken);
        var otherPrivateCount = await blockingExercises.CountAsync(
            exercise => !exercise.IsGlobal && !exercise.IsPublic && exercise.CreatedByUserId != me, cancellationToken);

        if (visible.Count > 0 || otherPrivateCount > 0)
        {
            throw new ConflictException(
                "Ce libellé est le seul de certains exercices : ajoutez-leur un autre libellé avant de le supprimer.",
                "tag_required_by_exercise")
            {
                Extensions = { ["exercises"] = visible, ["otherPrivateCount"] = otherPrivateCount },
            };
        }

        await db.Tags.Where(candidate => candidate.Id == tag.Id).ExecuteDeleteAsync(cancellationToken);
    }

    /// <summary>404 si ni global ni à moi ; 403 si global sans la permission.</summary>
    private async Task<Tag> FindEditableAsync(Guid id, CancellationToken cancellationToken)
    {
        var me = currentUser.Id;
        var tag = await db.Tags.SingleOrDefaultAsync(
                candidate => candidate.Id == id && (candidate.CreatedByUserId == null || candidate.CreatedByUserId == me),
                cancellationToken)
            ?? throw new NotFoundException("Libellé introuvable.", "tag_not_found");

        if (tag.CreatedByUserId is null && !await CanManageGlobalAsync(cancellationToken))
        {
            throw new ForbiddenException("Seul un administrateur peut modifier un libellé global.", "global_forbidden");
        }

        return tag;
    }

    /// <summary>
    /// Pas de doublon (insensible à la casse) avec un libellé global ni avec un libellé du même propriétaire.
    /// Pour un libellé global, le conflit n'est vérifié qu'avec les autres libellés globaux.
    /// </summary>
    private async Task EnsureAvailableAsync(string label, Guid? owner, Guid? exceptId, CancellationToken cancellationToken)
    {
        var lower = label.ToLower();
        var exists = await db.Tags.AnyAsync(
            tag => tag.Id != exceptId
                && (tag.CreatedByUserId == null || tag.CreatedByUserId == owner)
                && tag.Label.ToLower() == lower,
            cancellationToken);
        if (exists)
        {
            throw TagExists();
        }
    }

    private async Task SaveAsync(CancellationToken cancellationToken)
    {
        try
        {
            await db.SaveChangesAsync(cancellationToken);
        }
        catch (DbUpdateException exception) when (exception.UniqueViolationConstraint() == UniqueIndex)
        {
            throw TagExists();
        }
    }

    private Task<bool> CanManageGlobalAsync(CancellationToken cancellationToken) =>
        currentUser.HasPermissionAsync(PermissionSlugs.ManageGlobalTags, cancellationToken);

    private static TagResponse ToResponse(Tag tag) => new(tag.Id, tag.Label, tag.Type, tag.CreatedByUserId is null);

    private static ConflictException TagExists() => new("Ce libellé existe déjà.", "tag_exists");
}

public sealed class TagEndpoints : IEndpointGroup
{
    public void Map(IEndpointRouteBuilder app)
    {
        var group = app.MapGroup("/tags").WithTags("Tags").RequireAuthorization();

        group.MapGet("", async Task<Ok<List<TagResponse>>> ([AsParameters] TagListQuery query, TagService tags, CancellationToken ct) =>
                TypedResults.Ok(await tags.ListAsync(query, ct)))
            .WithName("ListTags")
            .WithSummary("Libellés globaux et les miens, par type puis libellé.");

        group.MapPost("", async Task<Created<TagResponse>> (CreateTagRequest request, TagService tags, CancellationToken ct) =>
            {
                var created = await tags.CreateAsync(request, ct);
                return TypedResults.Created($"/tags/{created.Id}", created);
            })
            .WithName("CreateTag")
            .WithSummary("Crée un libellé personnel (ou global avec la permission tags.manage_global).")
            .WithValidation<CreateTagRequest>()
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapPatch("/{id:guid}", async Task<Ok<TagResponse>> (Guid id, UpdateTagRequest request, TagService tags, CancellationToken ct) =>
                TypedResults.Ok(await tags.UpdateAsync(id, request, ct)))
            .WithName("UpdateTag")
            .WithSummary("Renomme ou change le type d'un de mes libellés (global : permission).")
            .WithValidation<UpdateTagRequest>()
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status409Conflict);

        group.MapDelete("/{id:guid}", async Task<NoContent> (Guid id, TagService tags, CancellationToken ct) =>
            {
                await tags.DeleteAsync(id, ct);
                return TypedResults.NoContent();
            })
            .WithName("DeleteTag")
            .WithSummary("Supprime un libellé (409 tag_required_by_exercise s'il est le seul d'un exercice).")
            .ProducesProblem(StatusCodes.Status404NotFound)
            .ProducesProblem(StatusCodes.Status409Conflict);
    }
}

public sealed class CreateTagRequestValidator : AbstractValidator<CreateTagRequest>
{
    public CreateTagRequestValidator()
    {
        RuleFor(request => request.Label)
            .Must(label => !string.IsNullOrWhiteSpace(label)).WithMessage("Le libellé est obligatoire.")
            .Must(label => label is null || label.Trim().Length <= Tag.LabelMaxLength)
            .WithMessage($"Le libellé ne doit pas dépasser {Tag.LabelMaxLength} caractères.");
        RuleFor(request => request.Type).NotNull().IsInEnum();
    }
}

public sealed class UpdateTagRequestValidator : AbstractValidator<UpdateTagRequest>
{
    public UpdateTagRequestValidator()
    {
        RuleFor(request => request.Label)
            .Must(label => !string.IsNullOrWhiteSpace(label)).WithMessage("Le libellé ne peut pas être vide.")
            .Must(label => label!.Trim().Length <= Tag.LabelMaxLength)
            .WithMessage($"Le libellé ne doit pas dépasser {Tag.LabelMaxLength} caractères.")
            .When(request => request.Label is not null);
        RuleFor(request => request.Type).IsInEnum().When(request => request.Type is not null);
    }
}
