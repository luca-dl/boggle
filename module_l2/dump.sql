--
-- PostgreSQL database dump
--

\restrict zDnExiB86RcXAqhbOVnxjNrfFk7Qd7KbGMzR0bKBsV3ea23SOW62qptrBprcXFe

-- Dumped from database version 18.7 (fc890652)
-- Dumped by pg_dump version 19.0 (Ubuntu 19.0-2.pgdg24.04+1)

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
-- Name: afficher_partie(integer); Type: FUNCTION; Schema: public; Owner: neondb_owner
--

CREATE FUNCTION public.afficher_partie(p_id_partie integer) RETURNS TABLE(id_partie integer, code_partie character varying, date_partie timestamp without time zone, statut text, regle_score text, grille jsonb, joueurs jsonb, gagnant text)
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


ALTER FUNCTION public.afficher_partie(p_id_partie integer) OWNER TO neondb_owner;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: participer; Type: TABLE; Schema: public; Owner: neondb_owner
--

CREATE TABLE public.participer (
    id_partie integer NOT NULL,
    id_utilisateur integer NOT NULL,
    score integer DEFAULT 0 NOT NULL,
    classement integer
);


ALTER TABLE public.participer OWNER TO neondb_owner;

--
-- Name: partie; Type: TABLE; Schema: public; Owner: neondb_owner
--

CREATE TABLE public.partie (
    id_partie integer NOT NULL,
    code_partie character varying(20) NOT NULL,
    date_partie timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    donnees_partie jsonb NOT NULL,
    CONSTRAINT ck_donnees_json_objet CHECK ((jsonb_typeof(donnees_partie) = 'object'::text))
);


ALTER TABLE public.partie OWNER TO neondb_owner;

--
-- Name: partie_id_partie_seq; Type: SEQUENCE; Schema: public; Owner: neondb_owner
--

CREATE SEQUENCE public.partie_id_partie_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.partie_id_partie_seq OWNER TO neondb_owner;

--
-- Name: partie_id_partie_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: neondb_owner
--

ALTER SEQUENCE public.partie_id_partie_seq OWNED BY public.partie.id_partie;


--
-- Name: tentatives; Type: TABLE; Schema: public; Owner: neondb_owner
--

CREATE TABLE public.tentatives (
    id integer NOT NULL,
    ip character varying(45) NOT NULL,
    quand timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.tentatives OWNER TO neondb_owner;

--
-- Name: tentatives_id_seq; Type: SEQUENCE; Schema: public; Owner: neondb_owner
--

CREATE SEQUENCE public.tentatives_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.tentatives_id_seq OWNER TO neondb_owner;

--
-- Name: tentatives_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: neondb_owner
--

ALTER SEQUENCE public.tentatives_id_seq OWNED BY public.tentatives.id;


--
-- Name: utilisateur; Type: TABLE; Schema: public; Owner: neondb_owner
--

CREATE TABLE public.utilisateur (
    id_utilisateur integer NOT NULL,
    pseudo character varying(50) NOT NULL,
    email character varying(150) NOT NULL,
    mot_de_passe text NOT NULL,
    avatar text,
    coordonnees text,
    profil_public boolean DEFAULT true NOT NULL,
    token_reset character varying(64),
    token_expire timestamp without time zone,
    date_inscription timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.utilisateur OWNER TO neondb_owner;

--
-- Name: utilisateur_id_utilisateur_seq; Type: SEQUENCE; Schema: public; Owner: neondb_owner
--

CREATE SEQUENCE public.utilisateur_id_utilisateur_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.utilisateur_id_utilisateur_seq OWNER TO neondb_owner;

--
-- Name: utilisateur_id_utilisateur_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: neondb_owner
--

ALTER SEQUENCE public.utilisateur_id_utilisateur_seq OWNED BY public.utilisateur.id_utilisateur;


--
-- Name: partie id_partie; Type: DEFAULT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.partie ALTER COLUMN id_partie SET DEFAULT nextval('public.partie_id_partie_seq'::regclass);


--
-- Name: tentatives id; Type: DEFAULT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.tentatives ALTER COLUMN id SET DEFAULT nextval('public.tentatives_id_seq'::regclass);


--
-- Name: utilisateur id_utilisateur; Type: DEFAULT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.utilisateur ALTER COLUMN id_utilisateur SET DEFAULT nextval('public.utilisateur_id_utilisateur_seq'::regclass);


--
-- Name: participer participer_pkey; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.participer
    ADD CONSTRAINT participer_pkey PRIMARY KEY (id_partie, id_utilisateur);


--
-- Name: partie partie_code_partie_key; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.partie
    ADD CONSTRAINT partie_code_partie_key UNIQUE (code_partie);


--
-- Name: partie partie_pkey; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.partie
    ADD CONSTRAINT partie_pkey PRIMARY KEY (id_partie);


--
-- Name: tentatives tentatives_pkey; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.tentatives
    ADD CONSTRAINT tentatives_pkey PRIMARY KEY (id);


--
-- Name: utilisateur utilisateur_email_key; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.utilisateur
    ADD CONSTRAINT utilisateur_email_key UNIQUE (email);


--
-- Name: utilisateur utilisateur_pkey; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.utilisateur
    ADD CONSTRAINT utilisateur_pkey PRIMARY KEY (id_utilisateur);


--
-- Name: utilisateur utilisateur_pseudo_key; Type: CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.utilisateur
    ADD CONSTRAINT utilisateur_pseudo_key UNIQUE (pseudo);


--
-- Name: idx_participer_utilisateur; Type: INDEX; Schema: public; Owner: neondb_owner
--

CREATE INDEX idx_participer_utilisateur ON public.participer USING btree (id_utilisateur);


--
-- Name: idx_partie_donnees_gin; Type: INDEX; Schema: public; Owner: neondb_owner
--

CREATE INDEX idx_partie_donnees_gin ON public.partie USING gin (donnees_partie);


--
-- Name: idx_partie_statut; Type: INDEX; Schema: public; Owner: neondb_owner
--

CREATE INDEX idx_partie_statut ON public.partie USING btree (((donnees_partie ->> 'statut'::text)));


--
-- Name: idx_tentatives_ip_quand; Type: INDEX; Schema: public; Owner: neondb_owner
--

CREATE INDEX idx_tentatives_ip_quand ON public.tentatives USING btree (ip, quand);


--
-- Name: participer participer_id_partie_fkey; Type: FK CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.participer
    ADD CONSTRAINT participer_id_partie_fkey FOREIGN KEY (id_partie) REFERENCES public.partie(id_partie) ON DELETE CASCADE;


--
-- Name: participer participer_id_utilisateur_fkey; Type: FK CONSTRAINT; Schema: public; Owner: neondb_owner
--

ALTER TABLE ONLY public.participer
    ADD CONSTRAINT participer_id_utilisateur_fkey FOREIGN KEY (id_utilisateur) REFERENCES public.utilisateur(id_utilisateur) ON DELETE CASCADE;


--
-- Name: DEFAULT PRIVILEGES FOR SEQUENCES; Type: DEFAULT ACL; Schema: public; Owner: cloud_admin
--

ALTER DEFAULT PRIVILEGES FOR ROLE cloud_admin IN SCHEMA public GRANT ALL ON SEQUENCES TO neon_superuser WITH GRANT OPTION;


--
-- Name: DEFAULT PRIVILEGES FOR TABLES; Type: DEFAULT ACL; Schema: public; Owner: cloud_admin
--

ALTER DEFAULT PRIVILEGES FOR ROLE cloud_admin IN SCHEMA public GRANT SELECT,INSERT,DELETE,TRUNCATE,MAINTAIN,UPDATE ON TABLES TO neon_superuser WITH GRANT OPTION;


--
-- PostgreSQL database dump complete
--

\unrestrict zDnExiB86RcXAqhbOVnxjNrfFk7Qd7KbGMzR0bKBsV3ea23SOW62qptrBprcXFe

