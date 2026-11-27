using Microsoft.EntityFrameworkCore;

namespace Flowlift.Api.Data;

public sealed class FlowliftDbContext(DbContextOptions<FlowliftDbContext> options) : DbContext(options)
{
    protected override void OnModelCreating(ModelBuilder modelBuilder)
    {
        modelBuilder.ApplyConfigurationsFromAssembly(typeof(FlowliftDbContext).Assembly);
    }
}
