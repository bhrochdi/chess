-- ============================================================
--  503 — schéma complet pour SQLite : l'état de la base MySQL après
--  sql/migrations/001 à 503, traduit table par table.
--
--  Règles des migrations SQLite :
--  - une migration MySQL ajoutée plus tard a sa jumelle ici, avec le
--    même numéro et le même nom ; ce fichier tient lieu de 001 à 503
--  - SQLite 3.27 au moins (mutualisé OVH) : pas de RETURNING, de
--    DROP COLUMN ni de colonne générée
--  - une instruction se termine par un point-virgule en fin de ligne
--  - dates DATETIME(3) en texte « AAAA-MM-JJ HH:MM:SS.mmm » UTC (SqlTime)
--  - pseudos, e-mails, noms de salons et de tournois en COLLATE unicode_ci
--    (collation de SqlitePdo) : sans casse ni accents, comme
--    utf8mb4_unicode_ci ; les identifiants restent comparés à l'octet
--  - SQLite ne borne pas un TEXT : chaque VARCHAR(n) / CHAR(n) de MySQL
--    devient un CHECK (length(colonne) <= n), qui refuse une valeur trop
--    longue comme le mode strict de MySQL
-- ============================================================

CREATE TABLE users (
  id            TEXT    NOT NULL PRIMARY KEY CHECK (length(id) <= 32),
  pseudo        TEXT    NOT NULL COLLATE unicode_ci CHECK (length(pseudo) <= 16),
  email         TEXT    DEFAULT NULL COLLATE unicode_ci CHECK (length(email) <= 120),
  provider      TEXT    NOT NULL DEFAULT 'local' CHECK (length(provider) <= 20),
  role          TEXT    NOT NULL DEFAULT 'user' CHECK (length(role) <= 10),
  pass_hash     TEXT    DEFAULT NULL CHECK (length(pass_hash) <= 255),
  banned        INTEGER NOT NULL DEFAULT 0,
  created_at    INTEGER NOT NULL,
  last_seen_at  TEXT    DEFAULT NULL
);
CREATE UNIQUE INDEX uniq_pseudo ON users (pseudo);
CREATE UNIQUE INDEX uniq_email ON users (email);
CREATE INDEX idx_users_last_seen ON users (last_seen_at);

CREATE TABLE admin_log (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  actor_id    TEXT    NOT NULL CHECK (length(actor_id) <= 32),
  action      TEXT    NOT NULL CHECK (length(action) <= 500),
  created_at  TEXT    NOT NULL
);
CREATE INDEX idx_admin_log_created ON admin_log (created_at);

CREATE TABLE games (
  id             TEXT    NOT NULL PRIMARY KEY CHECK (length(id) <= 16),
  mode           TEXT    NOT NULL CHECK (length(mode) <= 8),
  status         TEXT    NOT NULL CHECK (length(status) <= 10),
  owner_id       TEXT    NOT NULL CHECK (length(owner_id) <= 32),
  white_id       TEXT    DEFAULT NULL CHECK (length(white_id) <= 32),
  black_id       TEXT    DEFAULT NULL CHECK (length(black_id) <= 32),
  ai_level       TEXT    DEFAULT NULL CHECK (length(ai_level) <= 8),
  tc_base        INTEGER DEFAULT NULL,
  tc_inc         INTEGER DEFAULT NULL,
  white_ms       INTEGER DEFAULT NULL,
  black_ms       INTEGER DEFAULT NULL,
  clock_running  TEXT    DEFAULT NULL CHECK (length(clock_running) <= 1),
  clock_since    TEXT    DEFAULT NULL,
  draw_offer     TEXT    DEFAULT NULL CHECK (length(draw_offer) <= 1),
  result         TEXT    DEFAULT NULL CHECK (length(result) <= 7),
  reason         TEXT    DEFAULT NULL CHECK (length(reason) <= 12),
  created_at     TEXT    NOT NULL,
  updated_at     TEXT    NOT NULL
);
CREATE INDEX idx_games_lobby ON games (mode, status, updated_at);
CREATE INDEX idx_games_owner ON games (owner_id, status);
CREATE INDEX idx_games_white ON games (white_id, status);
CREATE INDEX idx_games_black ON games (black_id, status);

CREATE TABLE game_moves (
  game_id    TEXT    NOT NULL REFERENCES games (id) ON DELETE CASCADE CHECK (length(game_id) <= 16),
  ply        INTEGER NOT NULL,
  uci        TEXT    NOT NULL CHECK (length(uci) <= 5),
  san        TEXT    NOT NULL CHECK (length(san) <= 12),
  white_ms   INTEGER DEFAULT NULL,
  black_ms   INTEGER DEFAULT NULL,
  played_at  TEXT    NOT NULL,
  PRIMARY KEY (game_id, ply)
);

CREATE TABLE archived_stats (
  user_id  TEXT    NOT NULL PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  wins     INTEGER NOT NULL DEFAULT 0,
  losses   INTEGER NOT NULL DEFAULT 0,
  draws    INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE rooms (
  id           TEXT    NOT NULL PRIMARY KEY CHECK (length(id) <= 16),
  name         TEXT    NOT NULL COLLATE unicode_ci CHECK (length(name) <= 40),
  description  TEXT    NOT NULL DEFAULT '' CHECK (length(description) <= 200),
  position     INTEGER NOT NULL,
  archived     INTEGER NOT NULL DEFAULT 0,
  created_by   TEXT    DEFAULT NULL CHECK (length(created_by) <= 32),
  created_at   TEXT    NOT NULL
);
CREATE UNIQUE INDEX uniq_rooms_name ON rooms (name);

INSERT OR IGNORE INTO rooms (id, name, description, position, archived, created_by, created_at)
VALUES ('general', 'Général', 'Discussion générale du Cercle', 0, 0, NULL, strftime('%Y-%m-%d %H:%M:%f', 'now'));

CREATE TABLE room_messages (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  room_id     TEXT    NOT NULL REFERENCES rooms (id) ON DELETE CASCADE CHECK (length(room_id) <= 16),
  author_id   TEXT    NOT NULL CHECK (length(author_id) <= 32),
  body        TEXT    NOT NULL CHECK (length(body) <= 500),
  created_at  TEXT    NOT NULL
);
CREATE INDEX idx_room_messages_room ON room_messages (room_id, id);

CREATE TABLE direct_messages (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  sender_id     TEXT    NOT NULL CHECK (length(sender_id) <= 32),
  recipient_id  TEXT    NOT NULL CHECK (length(recipient_id) <= 32),
  body          TEXT    NOT NULL CHECK (length(body) <= 500),
  created_at    TEXT    NOT NULL
);
CREATE INDEX idx_dm_sender ON direct_messages (sender_id, recipient_id, id);
CREATE INDEX idx_dm_recipient ON direct_messages (recipient_id, sender_id, id);

CREATE TABLE dm_reads (
  user_id       TEXT    NOT NULL CHECK (length(user_id) <= 32),
  peer_id       TEXT    NOT NULL CHECK (length(peer_id) <= 32),
  last_read_id  INTEGER NOT NULL,
  PRIMARY KEY (user_id, peer_id)
);

CREATE TABLE game_comments (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  game_id     TEXT    NOT NULL CHECK (length(game_id) <= 16),
  author_id   TEXT    NOT NULL CHECK (length(author_id) <= 32),
  body        TEXT    NOT NULL CHECK (length(body) <= 500),
  created_at  TEXT    NOT NULL
);
CREATE INDEX idx_game_comments_game ON game_comments (game_id, id);

CREATE TABLE tournaments (
  id                 TEXT    NOT NULL PRIMARY KEY CHECK (length(id) <= 16),
  name               TEXT    NOT NULL COLLATE unicode_ci CHECK (length(name) <= 60),
  description        TEXT    NOT NULL DEFAULT '' CHECK (length(description) <= 500),
  format             TEXT    NOT NULL CHECK (length(format) <= 12),
  tc_base            INTEGER DEFAULT NULL,
  tc_inc             INTEGER DEFAULT NULL,
  status             TEXT    NOT NULL CHECK (length(status) <= 12),
  registration_open  INTEGER NOT NULL,
  planned_rounds     INTEGER DEFAULT NULL,
  current_round      INTEGER NOT NULL DEFAULT 0,
  created_by         TEXT    NOT NULL CHECK (length(created_by) <= 32),
  created_at         TEXT    NOT NULL,
  started_at         TEXT    DEFAULT NULL,
  finished_at        TEXT    DEFAULT NULL
);
CREATE UNIQUE INDEX uniq_tournaments_name ON tournaments (name);
CREATE INDEX idx_tournaments_status ON tournaments (status);

CREATE TABLE tournament_players (
  tournament_id  TEXT    NOT NULL REFERENCES tournaments (id) ON DELETE CASCADE CHECK (length(tournament_id) <= 16),
  user_id        TEXT    NOT NULL CHECK (length(user_id) <= 32),
  seq            INTEGER NOT NULL,
  PRIMARY KEY (tournament_id, user_id)
);
CREATE INDEX idx_tournament_players_seq ON tournament_players (tournament_id, seq);

CREATE TABLE tournament_pairings (
  tournament_id  TEXT    NOT NULL REFERENCES tournaments (id) ON DELETE CASCADE CHECK (length(tournament_id) <= 16),
  round          INTEGER NOT NULL,
  board          INTEGER NOT NULL,
  white_id       TEXT    DEFAULT NULL CHECK (length(white_id) <= 32),
  black_id       TEXT    DEFAULT NULL CHECK (length(black_id) <= 32),
  result         TEXT    DEFAULT NULL CHECK (length(result) <= 7),
  game_id        TEXT    DEFAULT NULL CHECK (length(game_id) <= 16),
  PRIMARY KEY (tournament_id, round, board)
);
CREATE INDEX idx_tournament_pairings_game ON tournament_pairings (game_id);

CREATE TABLE login_attempts (
  attempt_key   TEXT    NOT NULL CHECK (length(attempt_key) <= 67),
  attempted_at  INTEGER NOT NULL
);
CREATE INDEX idx_login_attempts ON login_attempts (attempt_key, attempted_at);
CREATE INDEX idx_login_attempts_at ON login_attempts (attempted_at);

CREATE TABLE throttle_hits (
  id       INTEGER PRIMARY KEY AUTOINCREMENT,
  hit_key  TEXT    NOT NULL CHECK (length(hit_key) <= 64),
  hit_at   INTEGER NOT NULL
);
CREATE INDEX idx_throttle_hits_key ON throttle_hits (hit_key, hit_at);
CREATE INDEX idx_throttle_hits_at ON throttle_hits (hit_at);
