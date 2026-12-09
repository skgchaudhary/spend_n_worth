-- Spend n Worth database schema. Run once in a new MySQL/MariaDB database (see docs/SETUP.md).

CREATE TABLE spendtype (
    name VARCHAR(100),
    PRIMARY KEY(name),
    INDEX(name)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE users (
    email VARCHAR(100) NOT NULL,
    pwd VARCHAR(1000) NOT NULL,
    PRIMARY KEY(email),
    INDEX(email)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- Create your login with your own email and the HASH of a long password (no default user is
-- created). Make the hash with: php tools/hash-password.php. A plain-text password can't log in.
-- INSERT INTO users(email, pwd) VALUES('you@example.com', '<hash from tools/hash-password.php>');

-- Failed logins, used to block password guessing. The app also creates this table if it is missing.
CREATE TABLE login_attempts (
    id INTEGER UNSIGNED NOT NULL AUTO_INCREMENT,
    ip VARCHAR(45) NOT NULL,
    email VARCHAR(100) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY(id),
    INDEX idx_ip_time (ip, attempted_at),
    INDEX idx_email_time (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE spendrecords (
    id INTEGER UNSIGNED NOT NULL AUTO_INCREMENT,
    spendtimestamp DATETIME NOT NULL,
    spendtype VARCHAR(100) NOT NULL,
    description VARCHAR(100) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    user VARCHAR(100) NOT NULL,
    PRIMARY KEY(id),
    INDEX(id),
    CONSTRAINT fk_spendtype_sr FOREIGN KEY(spendtype) REFERENCES spendtype(name) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_user_sr FOREIGN KEY(user) REFERENCES users(email) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE networth ( 
    id INTEGER UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100),
    amount DECIMAL(10, 2) NOT NULL,
    user VARCHAR(100) NOT NULL,
    PRIMARY KEY(id),
    INDEX(id),
    CONSTRAINT fk_user_nw FOREIGN KEY(user) REFERENCES users(email) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE networthyield ( 
    networthid INTEGER UNSIGNED NOT NULL,
    percent DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY(networthid),
    INDEX(networthid),
    CONSTRAINT fk_networthid_nwy FOREIGN KEY(networthid) REFERENCES networth(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

CREATE TABLE spendrecordsperiod (
    spendrecordsid INTEGER UNSIGNED NOT NULL,
    days INTEGER UNSIGNED NOT NULL,
    PRIMARY KEY(spendrecordsid),
    INDEX(spendrecordsid),
    CONSTRAINT fk_spendrecordsid_srp FOREIGN KEY(spendrecordsid) REFERENCES spendrecords(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
