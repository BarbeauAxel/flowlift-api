CREATE TABLE IF NOT EXISTS "__EFMigrationsHistory" (
    migration_id character varying(150) NOT NULL,
    product_version character varying(32) NOT NULL,
    CONSTRAINT pk___ef_migrations_history PRIMARY KEY (migration_id)
);

START TRANSACTION;
CREATE TABLE metrics (
    id uuid NOT NULL,
    key character varying(32) NOT NULL,
    label character varying(64) NOT NULL,
    unit character varying(16) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_metrics PRIMARY KEY (id)
);

CREATE TABLE permissions (
    id uuid NOT NULL,
    slug character varying(64) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_permissions PRIMARY KEY (id)
);

CREATE TABLE roles (
    id uuid NOT NULL,
    name character varying(32) NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_roles PRIMARY KEY (id)
);

CREATE TABLE role_permissions (
    role_id uuid NOT NULL,
    permission_id uuid NOT NULL,
    CONSTRAINT pk_role_permissions PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_permissions_permission_id FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_roles_role_id FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
);

CREATE TABLE exercise_likes (
    user_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    liked_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_exercise_likes PRIMARY KEY (user_id, exercise_id)
);

CREATE TABLE exercise_metrics (
    exercise_id uuid NOT NULL,
    metric_id uuid NOT NULL,
    CONSTRAINT pk_exercise_metrics PRIMARY KEY (exercise_id, metric_id),
    CONSTRAINT fk_exercise_metrics_metrics_metric_id FOREIGN KEY (metric_id) REFERENCES metrics (id) ON DELETE RESTRICT
);

CREATE TABLE exercise_tags (
    exercise_id uuid NOT NULL,
    tag_id uuid NOT NULL,
    CONSTRAINT pk_exercise_tags PRIMARY KEY (exercise_id, tag_id)
);

CREATE TABLE exercises (
    id uuid NOT NULL,
    label character varying(128) NOT NULL,
    difficulty smallint NOT NULL,
    is_public boolean NOT NULL,
    is_global boolean NOT NULL,
    likes_count integer NOT NULL DEFAULT 0,
    created_by_user_id uuid,
    deleted_at timestamp with time zone,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_exercises PRIMARY KEY (id),
    CONSTRAINT ck_exercises_difficulty_range CHECK (difficulty BETWEEN 1 AND 5),
    CONSTRAINT ck_exercises_global_is_public CHECK (NOT is_global OR is_public),
    CONSTRAINT ck_exercises_likes_count_positive CHECK (likes_count >= 0)
);

CREATE TABLE measurements (
    id uuid NOT NULL,
    user_id uuid NOT NULL,
    type character varying(32) NOT NULL,
    value numeric(6,2) NOT NULL,
    measured_at timestamp with time zone NOT NULL,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_measurements PRIMARY KEY (id),
    CONSTRAINT ck_measurements_value_positive CHECK (value > 0)
);

CREATE TABLE pictures (
    id uuid NOT NULL,
    path character varying(512) NOT NULL,
    taken_at timestamp with time zone,
    uploaded_by_user_id uuid,
    exercise_id uuid,
    workout_session_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_pictures PRIMARY KEY (id),
    CONSTRAINT ck_pictures_single_owner CHECK (num_nonnulls(exercise_id, workout_session_id) <= 1),
    CONSTRAINT fk_pictures_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE CASCADE
);

CREATE TABLE users (
    id uuid NOT NULL,
    username character varying(32) NOT NULL,
    email character varying(256) NOT NULL,
    password_hash character varying(256),
    google_id character varying(255),
    friend_code character varying(10) NOT NULL,
    birth_date date,
    weekly_goal integer NOT NULL DEFAULT 3,
    avatar_picture_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_users PRIMARY KEY (id),
    CONSTRAINT ck_users_email_lowercase CHECK (email = lower(email)),
    CONSTRAINT ck_users_friend_code_length CHECK (char_length(friend_code) = 10),
    CONSTRAINT ck_users_has_credential CHECK (password_hash IS NOT NULL OR google_id IS NOT NULL),
    CONSTRAINT ck_users_weekly_goal_range CHECK (weekly_goal BETWEEN 1 AND 7),
    CONSTRAINT fk_users_pictures_avatar_picture_id FOREIGN KEY (avatar_picture_id) REFERENCES pictures (id) ON DELETE SET NULL
);

CREATE TABLE refresh_tokens (
    id uuid NOT NULL,
    user_id uuid NOT NULL,
    token_hash character varying(128) NOT NULL,
    expires_at timestamp with time zone NOT NULL,
    revoked_at timestamp with time zone,
    replaced_by_token_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_refresh_tokens PRIMARY KEY (id),
    CONSTRAINT fk_refresh_tokens_refresh_tokens_replaced_by_token_id FOREIGN KEY (replaced_by_token_id) REFERENCES refresh_tokens (id) ON DELETE SET NULL,
    CONSTRAINT fk_refresh_tokens_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE tags (
    id uuid NOT NULL,
    label character varying(64) NOT NULL,
    type character varying(32) NOT NULL,
    created_by_user_id uuid,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_tags PRIMARY KEY (id),
    CONSTRAINT fk_tags_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE user_roles (
    user_id uuid NOT NULL,
    role_id uuid NOT NULL,
    CONSTRAINT pk_user_roles PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_user_roles_roles_role_id FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE workouts (
    id uuid NOT NULL,
    name character varying(128) NOT NULL,
    scheduled_day character varying(32),
    is_public boolean NOT NULL,
    is_global boolean NOT NULL,
    likes_count integer NOT NULL DEFAULT 0,
    created_by_user_id uuid,
    forked_from_workout_id uuid,
    deleted_at timestamp with time zone,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_workouts PRIMARY KEY (id),
    CONSTRAINT ck_workouts_global_is_public CHECK (NOT is_global OR is_public),
    CONSTRAINT ck_workouts_likes_count_positive CHECK (likes_count >= 0),
    CONSTRAINT ck_workouts_not_forked_from_itself CHECK (forked_from_workout_id <> id),
    CONSTRAINT fk_workouts_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_workouts_workouts_forked_from_workout_id FOREIGN KEY (forked_from_workout_id) REFERENCES workouts (id) ON DELETE SET NULL
);

CREATE TABLE workout_exercises (
    id uuid NOT NULL,
    workout_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    target_sets integer,
    target_reps integer,
    rest_time_seconds integer,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_workout_exercises PRIMARY KEY (id),
    CONSTRAINT ck_workout_exercises_order_positive CHECK ("order" >= 0),
    CONSTRAINT ck_workout_exercises_rest_time_positive CHECK (rest_time_seconds >= 0),
    CONSTRAINT ck_workout_exercises_target_reps_positive CHECK (target_reps > 0),
    CONSTRAINT ck_workout_exercises_target_sets_positive CHECK (target_sets > 0),
    CONSTRAINT fk_workout_exercises_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE RESTRICT,
    CONSTRAINT fk_workout_exercises_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES workouts (id) ON DELETE CASCADE
);

CREATE TABLE workout_likes (
    user_id uuid NOT NULL,
    workout_id uuid NOT NULL,
    liked_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_workout_likes PRIMARY KEY (user_id, workout_id),
    CONSTRAINT fk_workout_likes_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_likes_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES workouts (id) ON DELETE CASCADE
);

CREATE TABLE workout_sessions (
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
    CONSTRAINT pk_workout_sessions PRIMARY KEY (id),
    CONSTRAINT ck_workout_sessions_ended_after_started CHECK (ended_at IS NULL OR ended_at >= started_at),
    CONSTRAINT fk_workout_sessions_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_sessions_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES workouts (id) ON DELETE RESTRICT
);

CREATE TABLE workout_tags (
    workout_id uuid NOT NULL,
    tag_id uuid NOT NULL,
    CONSTRAINT pk_workout_tags PRIMARY KEY (workout_id, tag_id),
    CONSTRAINT fk_workout_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_tags_workouts_workout_id FOREIGN KEY (workout_id) REFERENCES workouts (id) ON DELETE CASCADE
);

CREATE TABLE session_exercises (
    id uuid NOT NULL,
    workout_session_id uuid NOT NULL,
    exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    score numeric,
    feedback character varying(1000),
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_session_exercises PRIMARY KEY (id),
    CONSTRAINT ck_session_exercises_order_positive CHECK ("order" >= 0),
    CONSTRAINT fk_session_exercises_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE RESTRICT,
    CONSTRAINT fk_session_exercises_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES workout_sessions (id) ON DELETE CASCADE
);

CREATE TABLE workout_session_tags (
    workout_session_id uuid NOT NULL,
    tag_id uuid NOT NULL,
    CONSTRAINT pk_workout_session_tags PRIMARY KEY (workout_session_id, tag_id),
    CONSTRAINT fk_workout_session_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_session_tags_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES workout_sessions (id) ON DELETE CASCADE
);

CREATE TABLE session_exercise_tags (
    session_exercise_id uuid NOT NULL,
    tag_id uuid NOT NULL,
    CONSTRAINT pk_session_exercise_tags PRIMARY KEY (session_exercise_id, tag_id),
    CONSTRAINT fk_session_exercise_tags_session_exercises_session_exercise_id FOREIGN KEY (session_exercise_id) REFERENCES session_exercises (id) ON DELETE CASCADE,
    CONSTRAINT fk_session_exercise_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
);

CREATE TABLE sets (
    id uuid NOT NULL,
    session_exercise_id uuid NOT NULL,
    "order" integer NOT NULL,
    type character varying(32) NOT NULL DEFAULT 'Normal',
    reps integer,
    created_at timestamp with time zone NOT NULL,
    updated_at timestamp with time zone NOT NULL,
    CONSTRAINT pk_sets PRIMARY KEY (id),
    CONSTRAINT ck_sets_order_positive CHECK ("order" >= 0),
    CONSTRAINT ck_sets_reps_positive CHECK (reps >= 0),
    CONSTRAINT fk_sets_session_exercises_session_exercise_id FOREIGN KEY (session_exercise_id) REFERENCES session_exercises (id) ON DELETE CASCADE
);

CREATE TABLE set_values (
    set_id uuid NOT NULL,
    metric_id uuid NOT NULL,
    value numeric(10,3) NOT NULL,
    CONSTRAINT pk_set_values PRIMARY KEY (set_id, metric_id),
    CONSTRAINT fk_set_values_metrics_metric_id FOREIGN KEY (metric_id) REFERENCES metrics (id) ON DELETE RESTRICT,
    CONSTRAINT fk_set_values_sets_set_id FOREIGN KEY (set_id) REFERENCES sets (id) ON DELETE CASCADE
);

CREATE INDEX ix_exercise_likes_exercise_id ON exercise_likes (exercise_id);

CREATE INDEX ix_exercise_metrics_metric_id ON exercise_metrics (metric_id);

CREATE INDEX ix_exercise_tags_tag_id ON exercise_tags (tag_id);

CREATE INDEX ix_exercises_created_by_user_id ON exercises (created_by_user_id);

CREATE INDEX ix_measurements_user_id_type_measured_at ON measurements (user_id, type, measured_at);

CREATE UNIQUE INDEX ix_metrics_key ON metrics (key);

CREATE UNIQUE INDEX ix_permissions_slug ON permissions (slug);

CREATE INDEX ix_pictures_exercise_id ON pictures (exercise_id);

CREATE INDEX ix_pictures_uploaded_by_user_id ON pictures (uploaded_by_user_id);

CREATE INDEX ix_pictures_workout_session_id ON pictures (workout_session_id);

CREATE INDEX ix_refresh_tokens_replaced_by_token_id ON refresh_tokens (replaced_by_token_id);

CREATE UNIQUE INDEX ix_refresh_tokens_token_hash ON refresh_tokens (token_hash);

CREATE INDEX ix_refresh_tokens_user_id ON refresh_tokens (user_id);

CREATE INDEX ix_role_permissions_permission_id ON role_permissions (permission_id);

CREATE UNIQUE INDEX ix_roles_name ON roles (name);

CREATE INDEX ix_session_exercise_tags_tag_id ON session_exercise_tags (tag_id);

CREATE INDEX ix_session_exercises_exercise_id ON session_exercises (exercise_id);

CREATE INDEX ix_session_exercises_workout_session_id_order ON session_exercises (workout_session_id, "order");

CREATE INDEX ix_set_values_metric_id ON set_values (metric_id);

CREATE INDEX ix_sets_session_exercise_id_order ON sets (session_exercise_id, "order");

CREATE INDEX ix_tags_created_by_user_id ON tags (created_by_user_id);

CREATE INDEX ix_user_roles_role_id ON user_roles (role_id);

CREATE UNIQUE INDEX ix_users_avatar_picture_id ON users (avatar_picture_id);

CREATE UNIQUE INDEX ix_users_email ON users (email);

CREATE UNIQUE INDEX ix_users_friend_code ON users (friend_code);

CREATE UNIQUE INDEX ix_users_google_id ON users (google_id);

CREATE INDEX ix_workout_exercises_exercise_id ON workout_exercises (exercise_id);

CREATE INDEX ix_workout_exercises_workout_id_order ON workout_exercises (workout_id, "order");

CREATE INDEX ix_workout_likes_workout_id ON workout_likes (workout_id);

CREATE INDEX ix_workout_session_tags_tag_id ON workout_session_tags (tag_id);

CREATE INDEX ix_workout_sessions_user_id_started_at ON workout_sessions (user_id, started_at DESC);

CREATE INDEX ix_workout_sessions_workout_id ON workout_sessions (workout_id);

CREATE INDEX ix_workout_tags_tag_id ON workout_tags (tag_id);

CREATE INDEX ix_workouts_created_by_user_id ON workouts (created_by_user_id);

CREATE INDEX ix_workouts_forked_from_workout_id ON workouts (forked_from_workout_id);

ALTER TABLE exercise_likes ADD CONSTRAINT fk_exercise_likes_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE CASCADE;

ALTER TABLE exercise_likes ADD CONSTRAINT fk_exercise_likes_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;

ALTER TABLE exercise_metrics ADD CONSTRAINT fk_exercise_metrics_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE CASCADE;

ALTER TABLE exercise_tags ADD CONSTRAINT fk_exercise_tags_exercises_exercise_id FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE CASCADE;

ALTER TABLE exercise_tags ADD CONSTRAINT fk_exercise_tags_tags_tag_id FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE;

ALTER TABLE exercises ADD CONSTRAINT fk_exercises_users_created_by_user_id FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE measurements ADD CONSTRAINT fk_measurements_users_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;

ALTER TABLE pictures ADD CONSTRAINT fk_pictures_users_uploaded_by_user_id FOREIGN KEY (uploaded_by_user_id) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE pictures ADD CONSTRAINT fk_pictures_workout_sessions_workout_session_id FOREIGN KEY (workout_session_id) REFERENCES workout_sessions (id) ON DELETE CASCADE;

CREATE UNIQUE INDEX ix_users_username_lower ON users (lower(username));

CREATE UNIQUE INDEX ix_tags_created_by_user_id_label_lower ON tags (created_by_user_id, lower(label)) NULLS NOT DISTINCT;

INSERT INTO "__EFMigrationsHistory" (migration_id, product_version)
VALUES ('20261127161749_Initial', '10.0.15');

COMMIT;

