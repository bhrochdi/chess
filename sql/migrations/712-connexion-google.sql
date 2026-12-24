-- ============================================================
--  712 — connexion avec un compte Google.
--  google_accounts : compte du site relié à un identifiant Google (« sub »), un pour un.
--  google_holds : connexion en attente d'un pseudo ou d'un mot de passe, une quinzaine de minutes.
--  Seule l'empreinte SHA-256 de son jeton est stockée.
-- ============================================================
CREATE TABLE IF NOT EXISTS google_accounts (
  google_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  user_id VARCHAR(32) NOT NULL,
  linked_at BIGINT NOT NULL,
  UNIQUE KEY uniq_google_accounts_user (user_id),
  CONSTRAINT fk_google_accounts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS google_holds (
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  google_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email VARCHAR(120) NOT NULL,
  expires_at BIGINT NOT NULL,
  KEY idx_google_holds_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
