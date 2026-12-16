DROP FUNCTION IF EXISTS afficher_partie(INT);
DROP TABLE IF EXISTS participer CASCADE;
DROP TABLE IF EXISTS partie CASCADE;
DROP TABLE IF EXISTS utilisateur CASCADE;

CREATE TABLE utilisateur (
    id_utilisateur SERIAL PRIMARY KEY,
    pseudo VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe TEXT NOT NULL,
    avatar TEXT,
    coordonnees TEXT,
    profil_public BOOLEAN NOT NULL DEFAULT TRUE,
    token_reset VARCHAR(64),
    token_expire TIMESTAMP,
    date_inscription TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE partie (
    id_partie SERIAL PRIMARY KEY,
    code_partie VARCHAR(20) NOT NULL UNIQUE,
    date_partie TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    donnees_partie JSONB NOT NULL,
    CONSTRAINT ck_donnees_json_objet CHECK (jsonb_typeof(donnees_partie) = 'object')
);

CREATE TABLE participer (
    id_partie INT NOT NULL REFERENCES partie(id_partie) ON DELETE CASCADE,
    id_utilisateur INT NOT NULL REFERENCES utilisateur(id_utilisateur) ON DELETE CASCADE,
    score INT NOT NULL DEFAULT 0,
    classement INT,
    PRIMARY KEY (id_partie, id_utilisateur)
);

CREATE TABLE IF NOT EXISTS tentatives (
    id SERIAL PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    quand TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_tentatives_ip_quand ON tentatives (ip, quand);
CREATE INDEX idx_partie_donnees_gin ON partie USING GIN (donnees_partie);
CREATE INDEX idx_partie_statut ON partie ((donnees_partie ->> 'statut'));
CREATE INDEX idx_participer_utilisateur ON participer (id_utilisateur);

CREATE OR REPLACE FUNCTION afficher_partie(p_id_partie INT)
RETURNS TABLE (
    id_partie INT,
    code_partie VARCHAR(20),
    date_partie TIMESTAMP,
    statut TEXT,
    regle_score TEXT,
    grille JSONB,
    joueurs JSONB,
    gagnant TEXT
)
LANGUAGE sql
AS $$
    SELECT
        p.id_partie,
        p.code_partie,
        p.date_partie,
        p.donnees_partie ->> 'statut',
        p.donnees_partie ->> 'regle_score',
        p.donnees_partie -> 'grille',
        p.donnees_partie -> 'joueurs',
        p.donnees_partie ->> 'gagnant'
    FROM partie p
    WHERE p.id_partie = p_id_partie;
$$;