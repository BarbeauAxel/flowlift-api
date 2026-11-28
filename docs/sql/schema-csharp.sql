--
-- PostgreSQL database dump
--

\restrict QyF2aUWrUc1EobyLkEwvWbtzJjdcacph7eagNZEfeaH42oeDBWKcNIkPfLOCmg0

-- Dumped from database version 17.12 (Debian 17.12-1.pgdg13+1)
-- Dumped by pg_dump version 17.12 (Debian 17.12-1.pgdg13+1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: unaccent; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS unaccent WITH SCHEMA public;


--
-- Name: EXTENSION unaccent; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION unaccent IS 'text search dictionary that removes accents';


--
-- Name: f_unaccent(text); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.f_unaccent(text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $_$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $_$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: __EFMigrationsHistory; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public."__EFMigrationsHistory" (
    migration_id character varying(150) NOT NULL,
    product_version character varying(32) NOT NULL
);


--
-- Name: exercise_likes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.exercise_likes (
    user_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    liked_at timestamp with time zone NOT NULL
);


--
-- Name: exercise_metrics; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.exercise_metrics (
    exercise_id uuid NOT NULL,
    metric_id uuid NOT NULL
);


--
-- Name: exercise_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.exercise_tags (
    exercise_id uuid NOT NULL,
    tag_id uuid NOT NULL
);


--
-- Name: exercises; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.exercises (
    id uuid NOT NULL,
    label character varying(128) NOT NULL,
    difficulty smallint NOT NULL,
    is_public boolean NOT NULL,
    is_global boolean NOT NULL,
    likes_count integer DEFAULT 0 NOT NULL,
    created_by_user_id uuid,
    deleted_at timestamp with time zone,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    image_picture_id uuid,
    CONSTRAINT ck_exercises_difficulty_range CHECK (((difficulty >= 1) AND (difficulty <= 5))),
    CONSTRAINT ck_exercises_global_is_public CHECK (((NOT is_global) OR is_public)),
    CONSTRAINT ck_exercises_likes_count_positive CHECK ((likes_count >= 0))
);


--
-- Name: measurements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.measurements (
    id uuid NOT NULL,
    user_id uuid NOT NULL,
    type character varying(32) NOT NULL,
    value numeric(6,2) NOT NULL,
    measured_at timestamp with time zone NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_measurements_value_positive CHECK ((value > (0)::numeric))
);


--
-- Name: metrics; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.metrics (
    id uuid NOT NULL,
    key character varying(32) NOT NULL,
    label character varying(64) NOT NULL,
    unit character varying(16) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL
);


--
-- Name: permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permissions (
    id uuid NOT NULL,
    slug character varying(64) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL
);


--
-- Name: pictures; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pictures (
    id uuid NOT NULL,
    path character varying(512) NOT NULL,
    taken_at timestamp with time zone,
    uploaded_by_user_id uuid,
    exercise_id uuid,
    workout_session_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_pictures_single_owner CHECK ((num_nonnulls(exercise_id, workout_session_id) <= 1))
);


--
-- Name: refresh_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.refresh_tokens (
    id uuid NOT NULL,
    user_id uuid NOT NULL,
    token_hash character varying(128) NOT NULL,
    expires_at timestamp with time zone NOT NULL,
    revoked_at timestamp with time zone,
    replaced_by_token_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL
);


--
-- Name: role_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.role_permissions (
    role_id uuid NOT NULL,
    permission_id uuid NOT NULL
);


--
-- Name: roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.roles (
    id uuid NOT NULL,
    name character varying(32) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL
);


--
-- Name: session_exercise_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.session_exercise_tags (
    session_exercise_id uuid NOT NULL,
    tag_id uuid NOT NULL
);


--
-- Name: session_exercises; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.session_exercises (
    id uuid NOT NULL,
    workout_session_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    score numeric,
    feedback character varying(1000),
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_session_exercises_order_positive CHECK (("order" >= 0))
);


--
-- Name: set_values; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.set_values (
    set_id uuid NOT NULL,
    metric_id uuid NOT NULL,
    value numeric(10,3) NOT NULL
);


--
-- Name: sets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sets (
    id uuid NOT NULL,
    session_exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    type character varying(32) DEFAULT 'Normal'::character varying NOT NULL,
    reps integer,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_sets_order_positive CHECK (("order" >= 0)),
    CONSTRAINT ck_sets_reps_positive CHECK ((reps >= 0))
);


--
-- Name: tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tags (
    id uuid NOT NULL,
    label character varying(64) NOT NULL,
    type character varying(32) NOT NULL,
    created_by_user_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL
);


--
-- Name: user_roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_roles (
    user_id uuid NOT NULL,
    role_id uuid NOT NULL
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id uuid NOT NULL,
    username character varying(32) NOT NULL,
    email character varying(256) NOT NULL,
    password_hash character varying(256),
    google_id character varying(255),
    friend_code character varying(10) NOT NULL,
    birth_date date,
    weekly_goal integer DEFAULT 3 NOT NULL,
    avatar_picture_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    time_zone character varying(64) DEFAULT 'Europe/Paris'::character varying NOT NULL,
    CONSTRAINT ck_users_email_lowercase CHECK (((email)::text = lower((email)::text))),
    CONSTRAINT ck_users_friend_code_length CHECK ((char_length((friend_code)::text) = 10)),
    CONSTRAINT ck_users_has_credential CHECK (((password_hash IS NOT NULL) OR (google_id IS NOT NULL))),
    CONSTRAINT ck_users_weekly_goal_range CHECK (((weekly_goal >= 1) AND (weekly_goal <= 7)))
);


--
-- Name: workout_exercises; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workout_exercises (
    id uuid NOT NULL,
    workout_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    target_sets integer,
    target_reps integer,
    rest_time_seconds integer,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_workout_exercises_order_positive CHECK (("order" >= 0)),
    CONSTRAINT ck_workout_exercises_rest_time_positive CHECK ((rest_time_seconds >= 0)),
    CONSTRAINT ck_workout_exercises_target_reps_positive CHECK ((target_reps > 0)),
    CONSTRAINT ck_workout_exercises_target_sets_positive CHECK ((target_sets > 0))
);


--
-- Name: workout_likes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workout_likes (
    user_id uuid NOT NULL,
    workout_id uuid NOT NULL,
    liked_at timestamp with time zone NOT NULL
);


--
-- Name: workout_session_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workout_session_tags (
    workout_session_id uuid NOT NULL,
    tag_id uuid NOT NULL
);


--
-- Name: workout_sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workout_sessions (
    id uuid NOT NULL,
    user_id uuid NOT NULL,
    workout_id uuid,
    name character varying(128) NOT NULL,
    started_at timestamp with time zone NOT NULL,
    ended_at timestamp with time zone,
    feedback character varying(1000),
    score numeric,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_workout_sessions_ended_after_started CHECK (((ended_at IS NULL) OR (ended_at >= started_at)))
);


--
-- Name: workout_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workout_tags (
    workout_id uuid NOT NULL,
    tag_id uuid NOT NULL
);


--
-- Name: workouts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.workouts (
    id uuid NOT NULL,
    name character varying(128) NOT NULL,
    scheduled_day character varying(32),
    is_public boolean NOT NULL,
    is_global boolean NOT NULL,
    likes_count integer DEFAULT 0 NOT NULL,
    created_by_user_id uuid,
    forked_from_workout_id uuid,
    deleted_at timestamp with time zone,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT ck_workouts_global_is_public CHECK (((NOT is_global) OR is_public)),
    CONSTRAINT ck_workouts_likes_count_positive CHECK ((likes_count >= 0)),
    CONSTRAINT ck_workouts_not_forked_from_itself CHECK ((forked_from_workout_id <> id))
);


--
-- Name: __EFMigrationsHistory pk___ef_migrations_history; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public."__EFMigrationsHistory"
    ADD CONSTRAINT pk___ef_migrations_history PRIMARY KEY (migration_id);


--
-- Name: exercise_likes pk_exercise_likes; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_likes
    ADD CONSTRAINT pk_exercise_likes PRIMARY KEY (user_id, exercise_id);


--
-- Name: exercise_metrics pk_exercise_metrics; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_metrics
    ADD CONSTRAINT pk_exercise_metrics PRIMARY KEY (exercise_id, metric_id);


--
-- Name: exercise_tags pk_exercise_tags; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_tags
    ADD CONSTRAINT pk_exercise_tags PRIMARY KEY (exercise_id, tag_id);


--
-- Name: exercises pk_exercises; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercises
    ADD CONSTRAINT pk_exercises PRIMARY KEY (id);


--
-- Name: measurements pk_measurements; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.measurements
    ADD CONSTRAINT pk_measurements PRIMARY KEY (id);


--
-- Name: metrics pk_metrics; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.metrics
    ADD CONSTRAINT pk_metrics PRIMARY KEY (id);


--
-- Name: permissions pk_permissions; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT pk_permissions PRIMARY KEY (id);


--
-- Name: pictures pk_pictures; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pictures
    ADD CONSTRAINT pk_pictures PRIMARY KEY (id);


--
-- Name: refresh_tokens pk_refresh_tokens; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refresh_tokens
    ADD CONSTRAINT pk_refresh_tokens PRIMARY KEY (id);


--
-- Name: role_permissions pk_role_permissions; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT pk_role_permissions PRIMARY KEY (role_id, permission_id);


--
-- Name: roles pk_roles; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT pk_roles PRIMARY KEY (id);


--
-- Name: session_exercise_tags pk_session_exercise_tags; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercise_tags
    ADD CONSTRAINT pk_session_exercise_tags PRIMARY KEY (session_exercise_id, tag_id);


--
-- Name: session_exercises pk_session_exercises; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercises
    ADD CONSTRAINT pk_session_exercises PRIMARY KEY (id);


--
-- Name: set_values pk_set_values; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.set_values
    ADD CONSTRAINT pk_set_values PRIMARY KEY (set_id, metric_id);


--
-- Name: sets pk_sets; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sets
    ADD CONSTRAINT pk_sets PRIMARY KEY (id);


--
-- Name: tags pk_tags; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT pk_tags PRIMARY KEY (id);


--
-- Name: user_roles pk_user_roles; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT pk_user_roles PRIMARY KEY (user_id, role_id);


--
-- Name: users pk_users; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT pk_users PRIMARY KEY (id);


--
-- Name: workout_exercises pk_workout_exercises; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_exercises
    ADD CONSTRAINT pk_workout_exercises PRIMARY KEY (id);


--
-- Name: workout_likes pk_workout_likes; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_likes
    ADD CONSTRAINT pk_workout_likes PRIMARY KEY (user_id, workout_id);


--
-- Name: workout_session_tags pk_workout_session_tags; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_session_tags
    ADD CONSTRAINT pk_workout_session_tags PRIMARY KEY (workout_session_id, tag_id);


--
-- Name: workout_sessions pk_workout_sessions; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_sessions
    ADD CONSTRAINT pk_workout_sessions PRIMARY KEY (id);


--
-- Name: workout_tags pk_workout_tags; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_tags
    ADD CONSTRAINT pk_workout_tags PRIMARY KEY (workout_id, tag_id);


--
-- Name: workouts pk_workouts; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workouts
    ADD CONSTRAINT pk_workouts PRIMARY KEY (id);


--
-- Name: ix_exercise_likes_exercise_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_exercise_likes_exercise_id ON public.exercise_likes USING btree (exercise_id);


--
-- Name: ix_exercise_metrics_metric_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_exercise_metrics_metric_id ON public.exercise_metrics USING btree (metric_id);


--
-- Name: ix_exercise_tags_tag_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_exercise_tags_tag_id ON public.exercise_tags USING btree (tag_id);


--
-- Name: ix_exercises_created_by_user_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_exercises_created_by_user_id ON public.exercises USING btree (created_by_user_id);


--
-- Name: ix_exercises_image_picture_id; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_exercises_image_picture_id ON public.exercises USING btree (image_picture_id);


--
-- Name: ix_measurements_user_id_type_measured_at; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_measurements_user_id_type_measured_at ON public.measurements USING btree (user_id, type, measured_at);


--
-- Name: ix_metrics_key; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_metrics_key ON public.metrics USING btree (key);


--
-- Name: ix_permissions_slug; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_permissions_slug ON public.permissions USING btree (slug);


--
-- Name: ix_pictures_exercise_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_pictures_exercise_id ON public.pictures USING btree (exercise_id);


--
-- Name: ix_pictures_uploaded_by_user_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_pictures_uploaded_by_user_id ON public.pictures USING btree (uploaded_by_user_id);


--
-- Name: ix_pictures_workout_session_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_pictures_workout_session_id ON public.pictures USING btree (workout_session_id);


--
-- Name: ix_refresh_tokens_replaced_by_token_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_refresh_tokens_replaced_by_token_id ON public.refresh_tokens USING btree (replaced_by_token_id);


--
-- Name: ix_refresh_tokens_token_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_refresh_tokens_token_hash ON public.refresh_tokens USING btree (token_hash);


--
-- Name: ix_refresh_tokens_user_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_refresh_tokens_user_id ON public.refresh_tokens USING btree (user_id);


--
-- Name: ix_role_permissions_permission_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_role_permissions_permission_id ON public.role_permissions USING btree (permission_id);


--
-- Name: ix_roles_name; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_roles_name ON public.roles USING btree (name);


--
-- Name: ix_session_exercise_tags_tag_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_session_exercise_tags_tag_id ON public.session_exercise_tags USING btree (tag_id);


--
-- Name: ix_session_exercises_exercise_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_session_exercises_exercise_id ON public.session_exercises USING btree (exercise_id);


--
-- Name: ix_session_exercises_workout_session_id_order; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_session_exercises_workout_session_id_order ON public.session_exercises USING btree (workout_session_id, "order");


--
-- Name: ix_set_values_metric_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_set_values_metric_id ON public.set_values USING btree (metric_id);


--
-- Name: ix_sets_session_exercise_id_order; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_sets_session_exercise_id_order ON public.sets USING btree (session_exercise_id, "order");


--
-- Name: ix_tags_created_by_user_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_tags_created_by_user_id ON public.tags USING btree (created_by_user_id);


--
-- Name: ix_tags_created_by_user_id_label_lower; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_tags_created_by_user_id_label_lower ON public.tags USING btree (created_by_user_id, lower((label)::text)) NULLS NOT DISTINCT;


--
-- Name: ix_user_roles_role_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_user_roles_role_id ON public.user_roles USING btree (role_id);


--
-- Name: ix_users_avatar_picture_id; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_users_avatar_picture_id ON public.users USING btree (avatar_picture_id);


--
-- Name: ix_users_email; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_users_email ON public.users USING btree (email);


--
-- Name: ix_users_friend_code; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_users_friend_code ON public.users USING btree (friend_code);


--
-- Name: ix_users_google_id; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_users_google_id ON public.users USING btree (google_id);


--
-- Name: ix_users_username_lower; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX ix_users_username_lower ON public.users USING btree (lower((username)::text));


--
-- Name: ix_workout_exercises_exercise_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_exercises_exercise_id ON public.workout_exercises USING btree (exercise_id);


--
-- Name: ix_workout_exercises_workout_id_order; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_exercises_workout_id_order ON public.workout_exercises USING btree (workout_id, "order");


--
-- Name: ix_workout_likes_workout_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_likes_workout_id ON public.workout_likes USING btree (workout_id);


--
-- Name: ix_workout_session_tags_tag_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_session_tags_tag_id ON public.workout_session_tags USING btree (tag_id);


--
-- Name: ix_workout_sessions_user_id_started_at; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_sessions_user_id_started_at ON public.workout_sessions USING btree (user_id, started_at DESC);


--
-- Name: ix_workout_sessions_workout_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_sessions_workout_id ON public.workout_sessions USING btree (workout_id);


--
-- Name: ix_workout_tags_tag_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workout_tags_tag_id ON public.workout_tags USING btree (tag_id);


--
-- Name: ix_workouts_created_by_user_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workouts_created_by_user_id ON public.workouts USING btree (created_by_user_id);


--
-- Name: ix_workouts_forked_from_workout_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_workouts_forked_from_workout_id ON public.workouts USING btree (forked_from_workout_id);


--
-- Name: exercise_likes fk_exercise_likes_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_likes
    ADD CONSTRAINT fk_exercise_likes_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE CASCADE;


--
-- Name: exercise_likes fk_exercise_likes_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_likes
    ADD CONSTRAINT fk_exercise_likes_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: exercise_metrics fk_exercise_metrics_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_metrics
    ADD CONSTRAINT fk_exercise_metrics_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE CASCADE;


--
-- Name: exercise_metrics fk_exercise_metrics_metrics_metric_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_metrics
    ADD CONSTRAINT fk_exercise_metrics_metrics_metric_id FOREIGN KEY (metric_id) REFERENCES public.metrics(id) ON DELETE RESTRICT;


--
-- Name: exercise_tags fk_exercise_tags_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_tags
    ADD CONSTRAINT fk_exercise_tags_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE CASCADE;


--
-- Name: exercise_tags fk_exercise_tags_tags_tag_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercise_tags
    ADD CONSTRAINT fk_exercise_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE CASCADE;


--
-- Name: exercises fk_exercises_pictures_image_picture_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercises
    ADD CONSTRAINT fk_exercises_pictures_image_picture_id FOREIGN KEY (image_picture_id) REFERENCES public.pictures(id) ON DELETE SET NULL;


--
-- Name: exercises fk_exercises_users_created_by_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.exercises
    ADD CONSTRAINT fk_exercises_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: measurements fk_measurements_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.measurements
    ADD CONSTRAINT fk_measurements_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: pictures fk_pictures_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pictures
    ADD CONSTRAINT fk_pictures_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE CASCADE;


--
-- Name: pictures fk_pictures_users_uploaded_by_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pictures
    ADD CONSTRAINT fk_pictures_users_uploaded_by_user_id FOREIGN KEY (uploaded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: pictures fk_pictures_workout_sessions_workout_session_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pictures
    ADD CONSTRAINT fk_pictures_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES public.workout_sessions(id) ON DELETE CASCADE;


--
-- Name: refresh_tokens fk_refresh_tokens_refresh_tokens_replaced_by_token_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refresh_tokens
    ADD CONSTRAINT fk_refresh_tokens_refresh_tokens_replaced_by_token_id FOREIGN KEY (replaced_by_token_id) REFERENCES public.refresh_tokens(id) ON DELETE SET NULL;


--
-- Name: refresh_tokens fk_refresh_tokens_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refresh_tokens
    ADD CONSTRAINT fk_refresh_tokens_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: role_permissions fk_role_permissions_permissions_permission_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT fk_role_permissions_permissions_permission_id FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;


--
-- Name: role_permissions fk_role_permissions_roles_role_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT fk_role_permissions_roles_role_id FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: session_exercise_tags fk_session_exercise_tags_session_exercises_session_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercise_tags
    ADD CONSTRAINT fk_session_exercise_tags_session_exercises_session_exercise_id FOREIGN KEY (session_exercise_id) REFERENCES public.session_exercises(id) ON DELETE CASCADE;


--
-- Name: session_exercise_tags fk_session_exercise_tags_tags_tag_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercise_tags
    ADD CONSTRAINT fk_session_exercise_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE CASCADE;


--
-- Name: session_exercises fk_session_exercises_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercises
    ADD CONSTRAINT fk_session_exercises_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE RESTRICT;


--
-- Name: session_exercises fk_session_exercises_workout_sessions_workout_session_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.session_exercises
    ADD CONSTRAINT fk_session_exercises_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES public.workout_sessions(id) ON DELETE CASCADE;


--
-- Name: set_values fk_set_values_metrics_metric_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.set_values
    ADD CONSTRAINT fk_set_values_metrics_metric_id FOREIGN KEY (metric_id) REFERENCES public.metrics(id) ON DELETE RESTRICT;


--
-- Name: set_values fk_set_values_sets_set_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.set_values
    ADD CONSTRAINT fk_set_values_sets_set_id FOREIGN KEY (set_id) REFERENCES public.sets(id) ON DELETE CASCADE;


--
-- Name: sets fk_sets_session_exercises_session_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sets
    ADD CONSTRAINT fk_sets_session_exercises_session_exercise_id FOREIGN KEY (session_exercise_id) REFERENCES public.session_exercises(id) ON DELETE CASCADE;


--
-- Name: tags fk_tags_users_created_by_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT fk_tags_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_roles fk_user_roles_roles_role_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT fk_user_roles_roles_role_id FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;


--
-- Name: user_roles fk_user_roles_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT fk_user_roles_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: users fk_users_pictures_avatar_picture_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT fk_users_pictures_avatar_picture_id FOREIGN KEY (avatar_picture_id) REFERENCES public.pictures(id) ON DELETE SET NULL;


--
-- Name: workout_exercises fk_workout_exercises_exercises_exercise_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_exercises
    ADD CONSTRAINT fk_workout_exercises_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES public.exercises(id) ON DELETE RESTRICT;


--
-- Name: workout_exercises fk_workout_exercises_workouts_workout_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_exercises
    ADD CONSTRAINT fk_workout_exercises_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES public.workouts(id) ON DELETE CASCADE;


--
-- Name: workout_likes fk_workout_likes_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_likes
    ADD CONSTRAINT fk_workout_likes_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: workout_likes fk_workout_likes_workouts_workout_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_likes
    ADD CONSTRAINT fk_workout_likes_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES public.workouts(id) ON DELETE CASCADE;


--
-- Name: workout_session_tags fk_workout_session_tags_tags_tag_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_session_tags
    ADD CONSTRAINT fk_workout_session_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE CASCADE;


--
-- Name: workout_session_tags fk_workout_session_tags_workout_sessions_workout_session_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_session_tags
    ADD CONSTRAINT fk_workout_session_tags_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES public.workout_sessions(id) ON DELETE CASCADE;


--
-- Name: workout_sessions fk_workout_sessions_users_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_sessions
    ADD CONSTRAINT fk_workout_sessions_users_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: workout_sessions fk_workout_sessions_workouts_workout_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_sessions
    ADD CONSTRAINT fk_workout_sessions_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES public.workouts(id) ON DELETE RESTRICT;


--
-- Name: workout_tags fk_workout_tags_tags_tag_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_tags
    ADD CONSTRAINT fk_workout_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE CASCADE;


--
-- Name: workout_tags fk_workout_tags_workouts_workout_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workout_tags
    ADD CONSTRAINT fk_workout_tags_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES public.workouts(id) ON DELETE CASCADE;


--
-- Name: workouts fk_workouts_users_created_by_user_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workouts
    ADD CONSTRAINT fk_workouts_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: workouts fk_workouts_workouts_forked_from_workout_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.workouts
    ADD CONSTRAINT fk_workouts_workouts_forked_from_workout_id FOREIGN KEY (forked_from_workout_id) REFERENCES public.workouts(id) ON DELETE SET NULL;


--
-- PostgreSQL database dump complete
--

\unrestrict QyF2aUWrUc1EobyLkEwvWbtzJjdcacph7eagNZEfeaH42oeDBWKcNIkPfLOCmg0

