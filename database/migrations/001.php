<?php

declare(strict_types=1);

return [
    'CREATE TABLE IF NOT EXISTS @sessions (id CHAR(64) PRIMARY KEY, created BIGINT NOT NULL,last_seen BIGINT NOT NULL, fingerprint CHAR(64), telemetry TEXT, label VARCHAR(24) DEFAULT \'unknown\', verified BIGINT DEFAULT 0)',
    'CREATE TABLE IF NOT EXISTS @requests (id CHAR(32) PRIMARY KEY, sid CHAR(64) NOT NULL, at_time BIGINT NOT NULL, route VARCHAR(255), ip VARCHAR(45), risk DOUBLE, category VARCHAR(20), decision VARCHAR(20), assessment TEXT, FOREIGN KEY(sid) REFERENCES @sessions(id) ON DELETE CASCADE)',
    'CREATE TABLE IF NOT EXISTS @challenges (nonce CHAR(64) PRIMARY KEY, sid CHAR(64) NOT NULL, issued BIGINT, expires BIGINT, purpose VARCHAR(12), FOREIGN KEY(sid) REFERENCES @sessions(id) ON DELETE CASCADE)',
    'CREATE TABLE IF NOT EXISTS @limits (id CHAR(64),bucket BIGINT,expires BIGINT,hits INT,PRIMARY KEY(id,bucket))',
    'CREATE TABLE IF NOT EXISTS @audit (at_time BIGINT,event VARCHAR(60),subject VARCHAR(128))',
    'CREATE TABLE IF NOT EXISTS @admins (name VARCHAR(64) PRIMARY KEY, password_hash VARCHAR(255))',
    'CREATE TABLE IF NOT EXISTS @settings (id INT PRIMARY KEY, body TEXT)',
    'CREATE TABLE IF NOT EXISTS @reference_data (kind VARCHAR(16) PRIMARY KEY, body LONGTEXT)',
    'CREATE TABLE IF NOT EXISTS @samples (id CHAR(64) PRIMARY KEY, dataset VARCHAR(64), at_time BIGINT, body TEXT)',
    'CREATE TABLE IF NOT EXISTS @models (id CHAR(32) PRIMARY KEY,created BIGINT,body LONGTEXT,checksum CHAR(64),validated INT)',
    'CREATE TABLE IF NOT EXISTS @active_model (id INT PRIMARY KEY, current_id CHAR(32), previous_id CHAR(32), FOREIGN KEY(current_id) REFERENCES @models(id), FOREIGN KEY(previous_id) REFERENCES @models(id))',
    'CREATE TABLE IF NOT EXISTS @jobs (id CHAR(32) PRIMARY KEY, created BIGINT, status VARCHAR(16), settings TEXT, progress TEXT)'
];
