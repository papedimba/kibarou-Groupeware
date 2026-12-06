-- Messagerie : conversation affichée à l'écran en ce moment (pas d'alerte pour qui la regarde).
ALTER TABLE conversation_members ADD COLUMN viewing_at DATETIME NULL;
