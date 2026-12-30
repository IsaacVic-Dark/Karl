CREATE TABLE IF NOT EXISTS foods (
    id            VARCHAR(40) NOT NULL PRIMARY KEY,
    name          VARCHAR(60) NOT NULL UNIQUE,
    unit          ENUM('each', 'g') NOT NULL,   -- values are for one item, or for 100 g
    calories      DOUBLE NOT NULL,
    protein       DOUBLE NOT NULL,
    fat           DOUBLE NULL,                  -- NULL means not recorded
    carbohydrates DOUBLE NULL,
    fibre         DOUBLE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS meals (
    id            CHAR(16) NOT NULL PRIMARY KEY,
    `date`        DATE NOT NULL,
    `type`        VARCHAR(10) NOT NULL,
    food          VARCHAR(60) NOT NULL,         -- copied, so history never changes
    quantity      DOUBLE NOT NULL,
    unit          ENUM('each', 'g') NOT NULL,
    calories      DOUBLE NOT NULL,
    protein       DOUBLE NOT NULL,
    fat           DOUBLE NULL,
    carbohydrates DOUBLE NULL,
    fibre         DOUBLE NULL,
    created       DATETIME NOT NULL,
    INDEX (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS profile (
    id       TINYINT NOT NULL PRIMARY KEY,      -- always 1: the app has one user
    sex      VARCHAR(6) NOT NULL,
    age      INT NOT NULL,
    height   DOUBLE NOT NULL,
    weight   DOUBLE NOT NULL,
    activity VARCHAR(10) NOT NULL,
    goal     INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
