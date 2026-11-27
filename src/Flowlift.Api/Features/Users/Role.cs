using Flowlift.Api.Data;

namespace Flowlift.Api.Features.Users;

public sealed class Role : Entity
{
    public const int NameMaxLength = 32;

    public string Name { get; set; } = string.Empty;

    public List<Permission> Permissions { get; set; } = [];
}
