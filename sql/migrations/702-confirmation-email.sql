-- ============================================================
--  702 — confirmation de l'adresse e-mail à l'inscription.
--  email_confirmed_at : NULL tant que le lien reçu par e-mail n'a pas été ouvert.
--  Les comptes inscrits avant cette migration sont considérés comme confirmés.
-- ============================================================
ALTER TABLE users ADD COLUMN email_confirmed_at DATETIME(3) DEFAULT NULL;

UPDATE users SET email_confirmed_at = UTC_TIMESTAMP(3) WHERE provider = 'local';

-- Jeton envoyé par e-mail : seule son empreinte SHA-256 est stockée, à usage unique.
-- Même jeu de caractères que users : MySQL refuse une clé étrangère entre deux jeux différents.
CREATE TABLE IF NOT EXISTS email_confirmations (
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  user_id VARCHAR(32) NOT NULL,
  expires_at BIGINT NOT NULL,
  KEY idx_email_confirmations_user (user_id),
  KEY idx_email_confirmations_expiry (expires_at),
  CONSTRAINT fk_email_confirmations_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
