using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Diagnostics;

namespace Flowlift.Api.Data;

public static class FlowliftDbContextOptionsExtensions
{
    /// <summary>
    /// Configuration commune à l'API, aux outils EF et aux tests : PostgreSQL + snake_case.
    /// <paramref name="connectionString"/> peut manquer quand l'application est construite par un outil
    /// (migration bundle avec --connection, génération du document OpenAPI) : elle est alors fournie plus tard.
    /// </summary>
    public static DbContextOptionsBuilder UseFlowliftPostgres(this DbContextOptionsBuilder options, string? connectionString) =>
        (string.IsNullOrWhiteSpace(connectionString) ? options.UseNpgsql() : options.UseNpgsql(connectionString))
            .UseSnakeCaseNamingConvention()
            // Ce warning signale exactement le piège documenté sur QueryFilters.SoftDelete
            // (navigation obligatoire vers une entité filtrée). Il est assumé et couvert par les tests.
            .ConfigureWarnings(warnings => warnings.Ignore(
                CoreEventId.PossibleIncorrectRequiredNavigationWithQueryFilterInteractionWarning));
}
