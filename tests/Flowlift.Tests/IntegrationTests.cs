namespace Flowlift.Tests;

/// <summary>
/// Tous les tests d'intégration partagent une seule instance de l'API et un seul conteneur PostgreSQL.
/// </summary>
[CollectionDefinition(Name)]
public sealed class IntegrationCollection : ICollectionFixture<FlowliftApiFactory>, ICollectionFixture<S3StorageFixture>
{
    public const string Name = "Integration";
}
