-- Base séparée pour les tests (Pest, RefreshDatabase). Exécuté à la première initialisation du volume ;
-- sur un volume existant : docker compose exec postgres createdb -U flowlift flowlift_test
CREATE DATABASE flowlift_test OWNER flowlift;
