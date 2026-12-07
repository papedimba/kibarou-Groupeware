-- Lot 13 : conversations favorites (étoile propre à chaque membre).
ALTER TABLE conversation_members ADD COLUMN favorite TINYINT(1) NOT NULL DEFAULT 0 AFTER notify;
