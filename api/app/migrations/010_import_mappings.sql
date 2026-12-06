-- zoho-import: column mappings (field → column of the uploaded file), one per file type. TEXT: too long for settings.value.
CREATE TABLE import_mappings (
  type VARCHAR(20) NOT NULL PRIMARY KEY,
  mapping TEXT NOT NULL,
  updated_at VARCHAR(20) NOT NULL
) {{table}}
