-- Lot 14 : boîte mail ouverte par le webmail, si elle diffère de l'email du compte (NULL = email du compte).
-- Une boîte n'appartient qu'à un compte (unicité, plusieurs NULL permis).
ALTER TABLE users ADD COLUMN mailbox VARCHAR(190) NULL AFTER email, ADD UNIQUE KEY uq_users_mailbox (mailbox);
