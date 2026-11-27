# syntax=docker/dockerfile:1
#
# Images de Flowlift API :
#   docker build -t flowlift-api .                        → API (cible par défaut « runtime »)
#   docker build --target migrator -t flowlift-migrator . → migration bundle EF Core
#
# Exécution : image ASP.NET « noble-chiseled-extra » (Ubuntu minimal sans shell ni gestionnaire de paquets,
# utilisateur non-root, avec ICU et tzdata : cultures françaises et fuseaux IANA). SkiaSharp embarque ses
# binaires natifs (SkiaSharp.NativeAssets.Linux.NoDependencies) : aucune bibliothèque système à ajouter.

ARG DOTNET_VERSION=10.0

# ---------- Build ----------
FROM mcr.microsoft.com/dotnet/sdk:${DOTNET_VERSION} AS build
WORKDIR /src
# Le contrat OpenAPI (docs/openapi.json) est généré et vérifié par la CI, pas dans l'image.
ENV OpenApiGenerateDocumentsOnBuild=false \
    DOTNET_NOLOGO=true \
    DOTNET_CLI_TELEMETRY_OPTOUT=true

# Restauration d'abord (couche mise en cache tant que les projets ne changent pas).
COPY global.json Flowlift.slnx dotnet-tools.json ./
COPY src/Flowlift.Api/Flowlift.Api.csproj src/Flowlift.Api/
# Runtime ciblé : seuls les binaires natifs Linux x64 (SkiaSharp…) sont publiés, pas ceux des 10 autres plateformes.
ARG RUNTIME_ID=linux-x64
RUN dotnet restore src/Flowlift.Api/Flowlift.Api.csproj --runtime ${RUNTIME_ID}

COPY src/ src/
RUN dotnet publish src/Flowlift.Api/Flowlift.Api.csproj \
        --configuration Release --no-restore --runtime ${RUNTIME_ID} --self-contained false \
        --output /app/publish -p:UseAppHost=false \
    && mkdir -p /app/storage

# ---------- Migration bundle ----------
FROM build AS bundle
RUN dotnet tool restore \
    && dotnet ef migrations bundle \
        --project src/Flowlift.Api/Flowlift.Api.csproj \
        --configuration Release --self-contained --target-runtime linux-x64 \
        --output /app/efbundle

FROM mcr.microsoft.com/dotnet/runtime-deps:${DOTNET_VERSION}-noble-chiseled-extra AS migrator
WORKDIR /app
COPY --from=bundle /app/efbundle ./efbundle
USER $APP_UID
# docker run --rm flowlift-migrator --connection "Host=…;Database=flowlift;Username=…;Password=…"
ENTRYPOINT ["/app/efbundle"]

# ---------- Exécution de l'API ----------
FROM mcr.microsoft.com/dotnet/aspnet:${DOTNET_VERSION}-noble-chiseled-extra AS runtime
WORKDIR /app
# Fichiers de l'application en lecture seule pour l'utilisateur de l'API ; seul le stockage local est inscriptible.
COPY --from=build /app/publish ./
COPY --from=build --chown=$APP_UID:$APP_UID /app/storage ./storage
USER $APP_UID
ENV ASPNETCORE_ENVIRONMENT=Production \
    ASPNETCORE_HTTP_PORTS=8080 \
    DOTNET_NOLOGO=true
EXPOSE 8080
# Pas de curl dans l'image : l'API sait interroger son propre /health.
HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=3 \
    CMD ["dotnet", "Flowlift.Api.dll", "healthcheck"]
ENTRYPOINT ["dotnet", "Flowlift.Api.dll"]
