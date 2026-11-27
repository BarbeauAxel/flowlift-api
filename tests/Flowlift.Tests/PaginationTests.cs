using Flowlift.Api.Common.Pagination;
using Flowlift.Api.Data;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.DependencyInjection;

namespace Flowlift.Tests;

[Collection(IntegrationCollection.Name)]
public sealed class PaginationTests(FlowliftApiFactory factory)
{
    [Theory]
    [InlineData(1, 20, 1, 20)]
    [InlineData(3, 20, 41, 5)]
    [InlineData(4, 20, 0, 0)]
    public async Task ToPagedResponseAsync_returns_requested_page_and_total(int page, int pageSize, int firstItem, int itemCount)
    {
        await using var scope = factory.Services.CreateAsyncScope();
        var db = scope.ServiceProvider.GetRequiredService<FlowliftDbContext>();

        // 45 lignes générées par PostgreSQL : un vrai IQueryable EF, sans entité.
        var query = db.Database
            .SqlQuery<int>($"SELECT generate_series(1, 45) AS \"Value\"")
            .OrderBy(value => value);

        var result = await query.ToPagedResponseAsync(new PagedRequest(page, pageSize));

        Assert.Equal(45, result.TotalCount);
        Assert.Equal(page, result.Page);
        Assert.Equal(pageSize, result.PageSize);
        Assert.Equal(itemCount, result.Items.Count);
        if (itemCount > 0)
        {
            Assert.Equal(firstItem, result.Items[0]);
        }
    }

    [Theory]
    [InlineData(1, 20, true)]
    [InlineData(1, 100, true)]
    [InlineData(0, 20, false)]
    [InlineData(1, 0, false)]
    [InlineData(1, 101, false)]
    public void PagedRequestValidator_enforces_bounds(int page, int pageSize, bool expectedValid)
    {
        var result = new PagedRequestValidator().Validate(new PagedRequest(page, pageSize));

        Assert.Equal(expectedValid, result.IsValid);
    }

    [Fact]
    public void PagedRequest_defaults_to_first_page_of_20()
    {
        var request = new PagedRequest();

        Assert.Equal(1, request.Page);
        Assert.Equal(20, request.PageSize);
    }
}
