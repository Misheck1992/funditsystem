// The smoke test's server: FIELD_API_URL, else the PHP built-in server on port 8091.
process.env.EXPO_PUBLIC_API_URL = process.env.FIELD_API_URL || "http://localhost:8091/index.php/field_api";
