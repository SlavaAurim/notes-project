CREATE TABLE notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL CHECK (typeof(user_id) = 'integer' AND user_id > 0),
    title TEXT NOT NULL,
    content TEXT NOT NULL,
    color TEXT NOT NULL,
    external_url TEXT,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    search_title TEXT NOT NULL DEFAULT '',
    search_content TEXT NOT NULL DEFAULT ''
);

CREATE INDEX notes_user_updated ON notes (user_id, updated_at DESC, id DESC);
