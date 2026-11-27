using Flowlift.Api.Data;
using Flowlift.Api.Features.Exercises;
using Flowlift.Api.Features.Sessions;

namespace Flowlift.Api.Features.Users;

/// <summary>
/// Photo rattachée au plus à un exercice OU à une séance (CHECK en base).
/// Une photo d'avatar n'a ni l'un ni l'autre : c'est <see cref="User.AvatarPictureId"/> qui la pointe.
/// </summary>
public sealed class Picture : Entity
{
    public const int PathMaxLength = 512;

    public string Path { get; set; } = string.Empty;

    public DateTimeOffset? TakenAt { get; set; }

    public Guid? UploadedByUserId { get; set; }

    public Guid? ExerciseId { get; set; }

    public Exercise? Exercise { get; set; }

    public Guid? WorkoutSessionId { get; set; }

    public WorkoutSession? WorkoutSession { get; set; }
}
