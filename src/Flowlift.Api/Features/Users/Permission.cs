using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Users;

public sealed class Permission : Entity
{
    public const int SlugMaxLength = 64;

    /// <summary>Identifiant stable, ex. "exercises.manage_global".</summary>
    public string Slug { get; set; } = string.Empty;
}
