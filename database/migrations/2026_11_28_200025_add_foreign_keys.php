<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Les 39 clés étrangères du schéma C#, avec leurs noms et leur ON DELETE exacts. Ajoutées après toutes les
| tables à cause des références circulaires (users ↔ pictures, exercises ↔ pictures).
| CASCADE : données personnelles ; SET NULL : contenu public conservé sans créateur, image ou avatar retirés ;
| RESTRICT : un exercice, une métrique ou un programme déjà utilisés ne se suppriment pas physiquement.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercise_likes', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_exercise_likes_exercises_exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_exercise_likes_users_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('exercise_metrics', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_exercise_metrics_exercises_exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('metric_id', 'fk_exercise_metrics_metrics_metric_id')->references('id')->on('metrics')->restrictOnDelete();
        });
        Schema::table('exercise_tags', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_exercise_tags_exercises_exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('tag_id', 'fk_exercise_tags_tags_tag_id')->references('id')->on('tags')->cascadeOnDelete();
        });
        Schema::table('exercises', function (Blueprint $table) {
            $table->foreign('image_picture_id', 'fk_exercises_pictures_image_picture_id')->references('id')->on('pictures')->nullOnDelete();
            $table->foreign('created_by_user_id', 'fk_exercises_users_created_by_user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('measurements', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_measurements_users_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('pictures', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_pictures_exercises_exercise_id')->references('id')->on('exercises')->cascadeOnDelete();
            $table->foreign('uploaded_by_user_id', 'fk_pictures_users_uploaded_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('workout_session_id', 'fk_pictures_workout_sessions_workout_session_id')->references('id')->on('workout_sessions')->cascadeOnDelete();
        });
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->foreign('replaced_by_token_id', 'fk_refresh_tokens_refresh_tokens_replaced_by_token_id')->references('id')->on('refresh_tokens')->nullOnDelete();
            $table->foreign('user_id', 'fk_refresh_tokens_users_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->foreign('permission_id', 'fk_role_permissions_permissions_permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $table->foreign('role_id', 'fk_role_permissions_roles_role_id')->references('id')->on('roles')->cascadeOnDelete();
        });
        Schema::table('session_exercise_tags', function (Blueprint $table) {
            $table->foreign('session_exercise_id', 'fk_session_exercise_tags_session_exercises_session_exercise_id')->references('id')->on('session_exercises')->cascadeOnDelete();
            $table->foreign('tag_id', 'fk_session_exercise_tags_tags_tag_id')->references('id')->on('tags')->cascadeOnDelete();
        });
        Schema::table('session_exercises', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_session_exercises_exercises_exercise_id')->references('id')->on('exercises')->restrictOnDelete();
            $table->foreign('workout_session_id', 'fk_session_exercises_workout_sessions_workout_session_id')->references('id')->on('workout_sessions')->cascadeOnDelete();
        });
        Schema::table('set_values', function (Blueprint $table) {
            $table->foreign('metric_id', 'fk_set_values_metrics_metric_id')->references('id')->on('metrics')->restrictOnDelete();
            $table->foreign('set_id', 'fk_set_values_sets_set_id')->references('id')->on('sets')->cascadeOnDelete();
        });
        Schema::table('sets', function (Blueprint $table) {
            $table->foreign('session_exercise_id', 'fk_sets_session_exercises_session_exercise_id')->references('id')->on('session_exercises')->cascadeOnDelete();
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->foreign('created_by_user_id', 'fk_tags_users_created_by_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('user_roles', function (Blueprint $table) {
            $table->foreign('role_id', 'fk_user_roles_roles_role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_user_roles_users_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('avatar_picture_id', 'fk_users_pictures_avatar_picture_id')->references('id')->on('pictures')->nullOnDelete();
        });
        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->foreign('exercise_id', 'fk_workout_exercises_exercises_exercise_id')->references('id')->on('exercises')->restrictOnDelete();
            $table->foreign('workout_id', 'fk_workout_exercises_workouts_workout_id')->references('id')->on('workouts')->cascadeOnDelete();
        });
        Schema::table('workout_likes', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_workout_likes_users_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('workout_id', 'fk_workout_likes_workouts_workout_id')->references('id')->on('workouts')->cascadeOnDelete();
        });
        Schema::table('workout_session_tags', function (Blueprint $table) {
            $table->foreign('tag_id', 'fk_workout_session_tags_tags_tag_id')->references('id')->on('tags')->cascadeOnDelete();
            $table->foreign('workout_session_id', 'fk_workout_session_tags_workout_sessions_workout_session_id')->references('id')->on('workout_sessions')->cascadeOnDelete();
        });
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_workout_sessions_users_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('workout_id', 'fk_workout_sessions_workouts_workout_id')->references('id')->on('workouts')->restrictOnDelete();
        });
        Schema::table('workout_tags', function (Blueprint $table) {
            $table->foreign('tag_id', 'fk_workout_tags_tags_tag_id')->references('id')->on('tags')->cascadeOnDelete();
            $table->foreign('workout_id', 'fk_workout_tags_workouts_workout_id')->references('id')->on('workouts')->cascadeOnDelete();
        });
        Schema::table('workouts', function (Blueprint $table) {
            $table->foreign('created_by_user_id', 'fk_workouts_users_created_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('forked_from_workout_id', 'fk_workouts_workouts_forked_from_workout_id')->references('id')->on('workouts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exercise_likes', function (Blueprint $table) {
            $table->dropForeign('fk_exercise_likes_exercises_exercise_id');
            $table->dropForeign('fk_exercise_likes_users_user_id');
        });
        Schema::table('exercise_metrics', function (Blueprint $table) {
            $table->dropForeign('fk_exercise_metrics_exercises_exercise_id');
            $table->dropForeign('fk_exercise_metrics_metrics_metric_id');
        });
        Schema::table('exercise_tags', function (Blueprint $table) {
            $table->dropForeign('fk_exercise_tags_exercises_exercise_id');
            $table->dropForeign('fk_exercise_tags_tags_tag_id');
        });
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropForeign('fk_exercises_pictures_image_picture_id');
            $table->dropForeign('fk_exercises_users_created_by_user_id');
        });
        Schema::table('measurements', function (Blueprint $table) {
            $table->dropForeign('fk_measurements_users_user_id');
        });
        Schema::table('pictures', function (Blueprint $table) {
            $table->dropForeign('fk_pictures_exercises_exercise_id');
            $table->dropForeign('fk_pictures_users_uploaded_by_user_id');
            $table->dropForeign('fk_pictures_workout_sessions_workout_session_id');
        });
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropForeign('fk_refresh_tokens_refresh_tokens_replaced_by_token_id');
            $table->dropForeign('fk_refresh_tokens_users_user_id');
        });
        Schema::table('role_permissions', function (Blueprint $table) {
            $table->dropForeign('fk_role_permissions_permissions_permission_id');
            $table->dropForeign('fk_role_permissions_roles_role_id');
        });
        Schema::table('session_exercise_tags', function (Blueprint $table) {
            $table->dropForeign('fk_session_exercise_tags_session_exercises_session_exercise_id');
            $table->dropForeign('fk_session_exercise_tags_tags_tag_id');
        });
        Schema::table('session_exercises', function (Blueprint $table) {
            $table->dropForeign('fk_session_exercises_exercises_exercise_id');
            $table->dropForeign('fk_session_exercises_workout_sessions_workout_session_id');
        });
        Schema::table('set_values', function (Blueprint $table) {
            $table->dropForeign('fk_set_values_metrics_metric_id');
            $table->dropForeign('fk_set_values_sets_set_id');
        });
        Schema::table('sets', function (Blueprint $table) {
            $table->dropForeign('fk_sets_session_exercises_session_exercise_id');
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->dropForeign('fk_tags_users_created_by_user_id');
        });
        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropForeign('fk_user_roles_roles_role_id');
            $table->dropForeign('fk_user_roles_users_user_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('fk_users_pictures_avatar_picture_id');
        });
        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->dropForeign('fk_workout_exercises_exercises_exercise_id');
            $table->dropForeign('fk_workout_exercises_workouts_workout_id');
        });
        Schema::table('workout_likes', function (Blueprint $table) {
            $table->dropForeign('fk_workout_likes_users_user_id');
            $table->dropForeign('fk_workout_likes_workouts_workout_id');
        });
        Schema::table('workout_session_tags', function (Blueprint $table) {
            $table->dropForeign('fk_workout_session_tags_tags_tag_id');
            $table->dropForeign('fk_workout_session_tags_workout_sessions_workout_session_id');
        });
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropForeign('fk_workout_sessions_users_user_id');
            $table->dropForeign('fk_workout_sessions_workouts_workout_id');
        });
        Schema::table('workout_tags', function (Blueprint $table) {
            $table->dropForeign('fk_workout_tags_tags_tag_id');
            $table->dropForeign('fk_workout_tags_workouts_workout_id');
        });
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropForeign('fk_workouts_users_created_by_user_id');
            $table->dropForeign('fk_workouts_workouts_forked_from_workout_id');
        });
    }
};
