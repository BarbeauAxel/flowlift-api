namespace Flowlift.Api.Common.Validation;

public static class ValidationExtensions
{
    /// <summary>
    /// Valide l'argument <typeparamref name="T"/> avant l'exécution du handler. Le validateur doit être
    /// enregistré (tous ceux de l'assembly le sont au démarrage).
    /// </summary>
    public static RouteHandlerBuilder WithValidation<T>(this RouteHandlerBuilder builder) =>
        builder
            .AddEndpointFilter<ValidationFilter<T>>()
            .ProducesValidationProblem();
}
