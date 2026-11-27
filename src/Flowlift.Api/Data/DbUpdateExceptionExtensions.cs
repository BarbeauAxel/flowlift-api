using Microsoft.EntityFrameworkCore;
using Npgsql;

namespace Flowlift.Api.Data;

public static class DbUpdateExceptionExtensions
{
    /// <returns>Le nom de l'index ou de la contrainte unique violé, ou null pour toute autre erreur.</returns>
    public static string? UniqueViolationConstraint(this DbUpdateException exception) =>
        exception.InnerException is PostgresException { SqlState: PostgresErrorCodes.UniqueViolation } postgres
            ? postgres.ConstraintName
            : null;
}
