-- Blocages temporaires. Même clé hachée que login_attempts, aucune adresse en clair.
CREATE TABLE IF NOT EXISTS security_blocks (
  attempt_key CHAR(67) NOT NULL PRIMARY KEY,
  expires_at BIGINT NOT NULL,
  KEY idx_security_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;

-- Compteurs par jour UTC, sans identifiant de visiteur.
CREATE TABLE IF NOT EXISTS audience_daily (
  visit_day DATE NOT NULL,
  screen VARCHAR(12) NOT NULL,
  visits BIGINT NOT NULL,
  PRIMARY KEY (visit_day, screen)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;
