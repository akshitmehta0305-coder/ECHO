-- ECHO Music integration tables. Apply only after reviewing this isolated migration.
CREATE TABLE IF NOT EXISTS music_favorites (
    user_id INT UNSIGNED NOT NULL,
    video_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, video_id),
    INDEX idx_music_favorites_created (user_id, created_at),
    CONSTRAINT fk_music_favorites_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS music_recently_played (
    user_id INT UNSIGNED NOT NULL,
    video_id CHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_played TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, video_id),
    INDEX idx_music_recent_user_played (user_id, last_played),
    CONSTRAINT fk_music_recent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS music_search_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    query VARCHAR(100) NOT NULL,
    searched_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_music_search_user_time (user_id, searched_at),
    CONSTRAINT fk_music_search_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS music_api_usage (
    usage_date DATE NOT NULL PRIMARY KEY,
    requests SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;
