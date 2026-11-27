using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Diagnostics;

namespace Flowlift.Api.Data;

public static class FlowliftDbContextOptionsExtensions
{
    /// <summary>
    /// Configuration commune à l'API, aux outils EF et aux tests : PostgreSQL + snake_case.
    /// </summary>
    public static DbContextOptionsBuilder UseFlowliftPostgres(this DbContextOptionsBuilder options, string connectionString) =>
        options
            .UseNpgsql(connectionString)
            .UseSnakeCaseNamingConvention()
            // Ce warning signale exactement le piège documenté sur QueryFilters.SoftDelete
            // (navigation obligatoire vers une entité filtrée). Il est assumé et couvert par les tests.
            .ConfigureWarnings(warnings => warnings.Ignore(
                CoreEventId.PossibleIncorrectRequiredNavigationWithQueryFilterInteractionWarning));
}
