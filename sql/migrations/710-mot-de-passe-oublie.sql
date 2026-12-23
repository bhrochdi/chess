-- ============================================================
--  710 — mot de passe oublié : jeton du lien envoyé par e-mail.
--  Seule son empreinte SHA-256 est stockée ; il sert une fois, jusqu'à son échéance.
-- ============================================================
CREATE TABLE IF NOT EXISTS password_resets (
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  user_id VARCHAR(32) NOT NULL,
  expires_at BIGINT NOT NULL,
  KEY idx_password_resets_user (user_id),
  KEY idx_password_resets_expiry (expires_at),
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
