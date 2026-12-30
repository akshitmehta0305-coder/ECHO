-- Roll back only the ECHO Music integration tables; existing ECHO tables are untouched.
DROP TABLE IF EXISTS music_search_history;
DROP TABLE IF EXISTS music_recently_played;
DROP TABLE IF EXISTS music_favorites;
DROP TABLE IF EXISTS music_api_usage;
