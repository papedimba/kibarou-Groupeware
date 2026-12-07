-- Lot 14 : boîte mail ouverte par le webmail, si elle diffère de l'email du compte (NULL = email du compte).
ALTER TABLE users ADD COLUMN mailbox VARCHAR(190) NULL AFTER email;
