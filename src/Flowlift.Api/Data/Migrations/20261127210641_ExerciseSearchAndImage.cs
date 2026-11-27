using System;
using Microsoft.EntityFrameworkCore.Migrations;

#nullable disable

namespace Flowlift.Api.Data.Migrations
{
    /// <inheritdoc />
    public partial class ExerciseSearchAndImage : Migration
    {
        /// <inheritdoc />
        protected override void Up(MigrationBuilder migrationBuilder)
        {
            migrationBuilder.AlterDatabase()
                .Annotation("Npgsql:PostgresExtension:unaccent", ",,");

            // Ajouté à la main : unaccent() n'est que STABLE (son dictionnaire peut changer), donc inutilisable
            // dans un index. Cette enveloppe IMMUTABLE fixe le dictionnaire et le schéma (indépendante du
            // search_path) : elle peut servir dans un index sur expression. Mappée sur FlowliftDbContext.Unaccent.
            migrationBuilder.Sql("""
                CREATE OR REPLACE FUNCTION f_unaccent(text) RETURNS text
                LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
                AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$;
                """);

            migrationBuilder.AddColumn<Guid>(
                name: "image_picture_id",
                table: "exercises",
                type: "uuid",
                nullable: true);

            migrationBuilder.CreateIndex(
                name: "ix_exercises_image_picture_id",
                table: "exercises",
                column: "image_picture_id",
                unique: true);

            migrationBuilder.AddForeignKey(
                name: "fk_exercises_pictures_image_picture_id",
                table: "exercises",
                column: "image_picture_id",
                principalTable: "pictures",
                principalColumn: "id",
                onDelete: ReferentialAction.SetNull);
        }

        /// <inheritdoc />
        protected override void Down(MigrationBuilder migrationBuilder)
        {
            migrationBuilder.Sql("DROP FUNCTION IF EXISTS f_unaccent(text);");

            migrationBuilder.DropForeignKey(
                name: "fk_exercises_pictures_image_picture_id",
                table: "exercises");

            migrationBuilder.DropIndex(
                name: "ix_exercises_image_picture_id",
                table: "exercises");

            migrationBuilder.DropColumn(
                name: "image_picture_id",
                table: "exercises");

            migrationBuilder.AlterDatabase()
                .OldAnnotation("Npgsql:PostgresExtension:unaccent", ",,");
        }
    }
}
