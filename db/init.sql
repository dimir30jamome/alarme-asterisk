-- Exécuté automatiquement au premier démarrage de MySQL
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS utilisateurs (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  login         VARCHAR(50)  NOT NULL UNIQUE,
  nom           VARCHAR(100) NOT NULL DEFAULT '',
  mot_de_passe  VARCHAR(255) NOT NULL,
  role          ENUM('admin','lecteur') NOT NULL DEFAULT 'admin',
  cree_le       DATETIME     NOT NULL,
  derniere_connexion DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une ligne par mouvement détecté
-- statut : ok | echec | desactive | ignore (anti-rafale) | en_cours
CREATE TABLE IF NOT EXISTS alertes (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  cree_le       DATETIME     NOT NULL,
  camera        VARCHAR(100) NOT NULL DEFAULT '',
  evenement     INT          NOT NULL DEFAULT 0,
  source        ENUM('motion','test') NOT NULL DEFAULT 'motion',
  image         VARCHAR(255) NULL,
  appel_statut  VARCHAR(20)  NOT NULL DEFAULT 'en_cours',
  sms_statut    VARCHAR(20)  NOT NULL DEFAULT 'en_cours',
  email_statut  VARCHAR(20)  NOT NULL DEFAULT 'en_cours',
  details       TEXT         NULL,
  INDEX idx_date (cree_le),
  INDEX idx_evt (evenement)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
