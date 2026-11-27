using System.Net;
using System.Net.Http.Json;
using Flowlift.Api.Features.Users;
using Microsoft.EntityFrameworkCore;

namespace Flowlift.Tests.Features.Users;

[Collection(IntegrationCollection.Name)]
public sealed class MeasurementTests(FlowliftApiFactory factory)
{
    [Fact]
    public async Task Create_defaults_measured_at_to_now()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PostAsJsonAsync("/me/measurements", new { type = "Height", value = 181.5m });

        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        var created = (await response.Content.ReadFromJsonAsync<MeasurementResponse>(TestJson.Options))!;
        Assert.Equal(MeasurementType.Height, created.Type);
        Assert.Equal(181.5m, created.Value);
        Assert.Equal(FlowliftApiFactory.FixedNow, created.MeasuredAt);
    }

    [Fact]
    public async Task Date_with_offset_is_stored_in_utc()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PostAsJsonAsync("/me/measurements",
            new { type = "Weight", value = 80m, measuredAt = "2026-01-10T18:00:00+01:00" });

        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
        var created = (await response.Content.ReadFromJsonAsync<MeasurementResponse>(TestJson.Options))!;
        var expected = new DateTimeOffset(2026, 1, 10, 17, 0, 0, TimeSpan.Zero);
        Assert.Equal(TimeSpan.Zero, created.MeasuredAt.Offset);
        Assert.Equal(expected, created.MeasuredAt);

        await using var db = factory.CreateDbContext();
        Assert.Equal(expected, (await db.Measurements.SingleAsync(m => m.Id == created.Id)).MeasuredAt);
    }

    [Theory]
    [InlineData("Weight", 19.99)]
    [InlineData("Weight", 400.01)]
    [InlineData("Height", 49)]
    [InlineData("Height", 261)]
    [InlineData("Weight", 80.123)] // 2 décimales maximum (numeric(6,2))
    public async Task Out_of_bounds_value_returns_400(string type, double value)
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PostAsJsonAsync("/me/measurements", new { type, value = (decimal)value });

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty("value", out _));
    }

    [Theory]
    [InlineData("Weight", 20)]
    [InlineData("Weight", 400)]
    [InlineData("Height", 50)]
    [InlineData("Height", 260)]
    public async Task Bound_values_are_accepted(string type, double value)
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PostAsJsonAsync("/me/measurements", new { type, value = (decimal)value });

        Assert.Equal(HttpStatusCode.Created, response.StatusCode);
    }

    [Fact]
    public async Task Future_date_is_refused()
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.PostAsJsonAsync("/me/measurements",
            new { type = "Weight", value = 80m, measuredAt = FlowliftApiFactory.FixedNow.AddDays(1) });

        var problem = await response.AssertProblemAsync(HttpStatusCode.BadRequest);
        Assert.True(problem.GetProperty("errors").TryGetProperty("measuredAt", out _));
    }

    [Fact]
    public async Task List_is_filtered_by_type_and_dates_and_sorted_ascending()
    {
        var (client, _) = await factory.CreateUserAsync();
        var day = FlowliftApiFactory.FixedNow.AddDays(-10);
        foreach (var (offset, value) in new[] { (5, 78m), (1, 80m), (8, 77m), (3, 79m) })
        {
            await client.PostAsJsonAsync("/me/measurements", new { type = "Weight", value, measuredAt = day.AddDays(offset) });
        }

        await client.PostAsJsonAsync("/me/measurements", new { type = "Height", value = 180m, measuredAt = day.AddDays(4) });

        var all = await client.GetFromJsonAsync<List<MeasurementResponse>>("/me/measurements?type=Weight", TestJson.Options);
        var from = Uri.EscapeDataString(day.AddDays(2).ToOffset(TimeSpan.FromHours(1)).ToString("O"));
        var to = Uri.EscapeDataString(day.AddDays(5).ToString("O"));
        var window = await client.GetFromJsonAsync<List<MeasurementResponse>>($"/me/measurements?type=Weight&from={from}&to={to}", TestJson.Options);

        Assert.Equal([80m, 79m, 78m, 77m], all!.Select(m => m.Value));
        Assert.All(all!, m => Assert.Equal(MeasurementType.Weight, m.Type));
        Assert.Equal([79m, 78m], window!.Select(m => m.Value));
    }

    [Theory]
    [InlineData("/me/measurements")]
    [InlineData("/me/measurements?type=Poids")]
    public async Task List_without_valid_type_returns_400(string url)
    {
        var (client, _) = await factory.CreateUserAsync();

        var response = await client.GetAsync(url);

        await response.AssertProblemAsync(HttpStatusCode.BadRequest);
    }

    [Fact]
    public async Task Deleting_own_measurement_returns_204_and_someone_elses_returns_404()
    {
        var (client, _) = await factory.CreateUserAsync();
        var (otherClient, _) = await factory.CreateUserAsync();
        var mine = (await (await client.PostAsJsonAsync("/me/measurements", new { type = "Weight", value = 80m })).Content.ReadFromJsonAsync<MeasurementResponse>(TestJson.Options))!;
        var theirs = (await (await otherClient.PostAsJsonAsync("/me/measurements", new { type = "Weight", value = 70m })).Content.ReadFromJsonAsync<MeasurementResponse>(TestJson.Options))!;

        var deleteTheirs = await client.DeleteAsync($"/me/measurements/{theirs.Id}");
        var deleteMine = await client.DeleteAsync($"/me/measurements/{mine.Id}");

        await deleteTheirs.AssertProblemAsync(HttpStatusCode.NotFound, "measurement_not_found");
        Assert.Equal(HttpStatusCode.NoContent, deleteMine.StatusCode);
        await using var db = factory.CreateDbContext();
        Assert.True(await db.Measurements.AnyAsync(m => m.Id == theirs.Id));
        Assert.False(await db.Measurements.AnyAsync(m => m.Id == mine.Id));
    }
}
