--
-- PostgreSQL database dump
--

\restrict rCMCyyEzdgEBbsfJg3kMxI8tMAhfOu0DbcpcrUjAFzega8l1XtCtJP3EP46p3c9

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
-- Data for Name: exercises; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000001', 'Développé couché', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000002', 'Développé incliné haltères', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000003', 'Écarté à la poulie', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000004', 'Pompes', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000005', 'Dips', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000006', 'Squat', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000007', 'Soulevé de terre', 4, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000008', 'Soulevé de terre jambes tendues', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000009', 'Presse à cuisses', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000010', 'Fentes haltères', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000011', 'Leg extension', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000012', 'Leg curl allongé', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000013', 'Hip thrust', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000014', 'Mollets debout à la machine', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000015', 'Tractions', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000016', 'Tirage vertical à la poulie', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000017', 'Rowing barre', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000018', 'Rowing haltère un bras', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000019', 'Tirage horizontal à la poulie', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000020', 'Développé militaire', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000021', 'Élévations latérales', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000022', 'Oiseau haltères', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000023', 'Curl biceps barre', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000024', 'Curl marteau', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000025', 'Extension triceps à la poulie', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000026', 'Barre au front', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000027', 'Gainage', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000028', 'Crunch', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000029', 'Relevé de jambes suspendu', 3, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000030', 'Curl poignets', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000031', 'Course sur tapis', 1, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);
INSERT INTO public.exercises (id, label, difficulty, is_public, is_global, likes_count, created_by_user_id, deleted_at, created_at, updated_at, image_picture_id) VALUES ('00000000-0000-7000-8000-000500000032', 'Rameur', 2, true, true, 0, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00', NULL);


--
-- Data for Name: metrics; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.metrics (id, key, label, unit, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000300000001', 'weight', 'Poids', 'kg', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.metrics (id, key, label, unit, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000300000002', 'duration', 'Durée', 's', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.metrics (id, key, label, unit, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000300000003', 'distance', 'Distance', 'm', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: exercise_metrics; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000001', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000002', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000003', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000006', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000007', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000008', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000009', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000010', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000011', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000012', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000013', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000014', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000016', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000017', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000018', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000019', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000020', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000021', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000022', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000023', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000024', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000025', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000026', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000027', '00000000-0000-7000-8000-000300000002');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000030', '00000000-0000-7000-8000-000300000001');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000031', '00000000-0000-7000-8000-000300000002');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000031', '00000000-0000-7000-8000-000300000003');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000032', '00000000-0000-7000-8000-000300000002');
INSERT INTO public.exercise_metrics (exercise_id, metric_id) VALUES ('00000000-0000-7000-8000-000500000032', '00000000-0000-7000-8000-000300000003');


--
-- Data for Name: tags; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000001', 'Pectoraux', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000002', 'Dos', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000003', 'Épaules', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000004', 'Biceps', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000005', 'Triceps', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000006', 'Avant-bras', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000007', 'Abdos', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000008', 'Quadriceps', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000009', 'Ischios', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000010', 'Fessiers', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000011', 'Mollets', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.tags (id, label, type, created_by_user_id, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000400000012', 'Cardio', 'Muscle', NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: exercise_tags; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000001', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000001', '00000000-0000-7000-8000-000400000003');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000001', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000002', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000002', '00000000-0000-7000-8000-000400000003');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000003', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000004', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000004', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000005', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000005', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000006', '00000000-0000-7000-8000-000400000008');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000006', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000007', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000007', '00000000-0000-7000-8000-000400000009');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000007', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000008', '00000000-0000-7000-8000-000400000009');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000008', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000009', '00000000-0000-7000-8000-000400000008');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000009', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000010', '00000000-0000-7000-8000-000400000008');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000010', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000011', '00000000-0000-7000-8000-000400000008');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000012', '00000000-0000-7000-8000-000400000009');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000013', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000014', '00000000-0000-7000-8000-000400000011');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000015', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000015', '00000000-0000-7000-8000-000400000004');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000016', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000016', '00000000-0000-7000-8000-000400000004');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000017', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000018', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000019', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000020', '00000000-0000-7000-8000-000400000003');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000020', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000021', '00000000-0000-7000-8000-000400000003');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000022', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000022', '00000000-0000-7000-8000-000400000003');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000023', '00000000-0000-7000-8000-000400000004');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000024', '00000000-0000-7000-8000-000400000004');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000024', '00000000-0000-7000-8000-000400000006');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000025', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000026', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000027', '00000000-0000-7000-8000-000400000007');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000028', '00000000-0000-7000-8000-000400000007');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000029', '00000000-0000-7000-8000-000400000007');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000030', '00000000-0000-7000-8000-000400000006');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000031', '00000000-0000-7000-8000-000400000012');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000032', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.exercise_tags (exercise_id, tag_id) VALUES ('00000000-0000-7000-8000-000500000032', '00000000-0000-7000-8000-000400000012');


--
-- Data for Name: permissions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.permissions (id, slug, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000200000001', 'exercises.manage_global', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.permissions (id, slug, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000200000002', 'workouts.manage_global', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.permissions (id, slug, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000200000003', 'tags.manage_global', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: roles; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.roles (id, name, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000100000001', 'user', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.roles (id, name, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000100000002', 'admin', '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: role_permissions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.role_permissions (role_id, permission_id) VALUES ('00000000-0000-7000-8000-000100000002', '00000000-0000-7000-8000-000200000001');
INSERT INTO public.role_permissions (role_id, permission_id) VALUES ('00000000-0000-7000-8000-000100000002', '00000000-0000-7000-8000-000200000002');
INSERT INTO public.role_permissions (role_id, permission_id) VALUES ('00000000-0000-7000-8000-000100000002', '00000000-0000-7000-8000-000200000003');


--
-- Data for Name: workouts; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.workouts (id, name, scheduled_day, is_public, is_global, likes_count, created_by_user_id, forked_from_workout_id, deleted_at, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000600000001', 'Pecs - Triceps', NULL, true, true, 0, NULL, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workouts (id, name, scheduled_day, is_public, is_global, likes_count, created_by_user_id, forked_from_workout_id, deleted_at, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000600000002', 'Dos - Biceps', NULL, true, true, 0, NULL, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workouts (id, name, scheduled_day, is_public, is_global, likes_count, created_by_user_id, forked_from_workout_id, deleted_at, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000600000003', 'Jambes', NULL, true, true, 0, NULL, NULL, NULL, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: workout_exercises; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000101', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000001', 1, 4, 8, 120, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000102', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000002', 2, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000103', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000003', 3, 3, 12, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000104', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000005', 4, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000105', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000026', 5, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000106', '00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000500000025', 6, 3, 12, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000201', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000015', 1, 4, 8, 120, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000202', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000017', 2, 4, 8, 120, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000203', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000016', 3, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000204', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000018', 4, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000205', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000023', 5, 3, 10, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000206', '00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000500000024', 6, 3, 12, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000301', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000006', 1, 4, 6, 180, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000302', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000009', 2, 3, 10, 120, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000303', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000008', 3, 3, 10, 120, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000304', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000010', 4, 3, 10, 90, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000305', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000012', 5, 3, 12, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000306', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000011', 6, 3, 12, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');
INSERT INTO public.workout_exercises (id, workout_id, exercise_id, "order", target_sets, target_reps, rest_time_seconds, created_at, updated_at) VALUES ('00000000-0000-7000-8000-000700000307', '00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000500000014', 7, 4, 15, 60, '2026-11-27 23:12:55.11854+00', '2026-11-27 23:12:55.11854+00');


--
-- Data for Name: workout_tags; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000400000001');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000001', '00000000-0000-7000-8000-000400000005');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000400000002');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000002', '00000000-0000-7000-8000-000400000004');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000400000008');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000400000009');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000400000010');
INSERT INTO public.workout_tags (workout_id, tag_id) VALUES ('00000000-0000-7000-8000-000600000003', '00000000-0000-7000-8000-000400000011');


--
-- PostgreSQL database dump complete
--

\unrestrict rCMCyyEzdgEBbsfJg3kMxI8tMAhfOu0DbcpcrUjAFzega8l1XtCtJP3EP46p3c9

