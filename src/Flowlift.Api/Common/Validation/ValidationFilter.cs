using System.Text.Json;
using FluentValidation;

namespace Flowlift.Api.Common.Validation;

/// <summary>
/// Valide l'argument de type <typeparamref name="T"/> (corps de requête ou paramètres [AsParameters])
/// avec son <see cref="IValidator{T}"/> et renvoie un 400 ValidationProblem (RFC 9457) en cas d'échec.
/// </summary>
public sealed class ValidationFilter<T>(IValidator<T> validator) : IEndpointFilter
{
    public async ValueTask<object?> InvokeAsync(EndpointFilterInvocationContext context, EndpointFilterDelegate next)
    {
        var argument = context.Arguments.OfType<T>().FirstOrDefault();
        if (argument is null)
        {
            // Corps absent : le binding a déjà échoué ou le corps est "null".
            return TypedResults.ValidationProblem(new Dictionary<string, string[]>
            {
                [string.Empty] = ["Le corps de la requête est obligatoire."],
            });
        }

        var result = await validator.ValidateAsync(argument, context.HttpContext.RequestAborted);
        if (result.IsValid)
        {
            return await next(context);
        }

        var errors = result.Errors
            .GroupBy(error => ToCamelCasePath(error.PropertyName))
            .ToDictionary(group => group.Key, group => group.Select(error => error.ErrorMessage).Distinct().ToArray());

        return TypedResults.ValidationProblem(errors);
    }

    /// <summary>"Sets[0].RepCount" → "sets[0].repCount".</summary>
    private static string ToCamelCasePath(string propertyName) =>
        string.Join('.', propertyName.Split('.').Select(JsonNamingPolicy.CamelCase.ConvertName));
}
