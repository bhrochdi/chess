ALTER TABLE users ADD COLUMN bio TEXT DEFAULT NULL CHECK (length(bio) <= 160);
ALTER TABLE users ADD COLUMN avatar_url TEXT DEFAULT NULL CHECK (length(avatar_url) <= 255);
