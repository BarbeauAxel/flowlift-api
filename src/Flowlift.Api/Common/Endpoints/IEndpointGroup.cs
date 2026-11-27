namespace Flowlift.Api.Common.Endpoints;

/// <summary>
/// Point d'entrée des routes d'une fonctionnalité. Chaque implémentation déclare
/// son <c>MapGroup("/xxx")</c> et son tag OpenAPI ; elle est découverte au démarrage
/// par <see cref="EndpointGroupExtensions.MapEndpointGroups"/>.
/// </summary>
public interface IEndpointGroup
{
    void Map(IEndpointRouteBuilder app);
}
