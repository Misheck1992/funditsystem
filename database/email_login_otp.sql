-- Run against the application database before uploading the authentication files.
CREATE TABLE IF NOT EXISTS auth_login_otps (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 employee_id INT NOT NULL,
 token_hash CHAR(64) NOT NULL,
 code_hash CHAR(64) NOT NULL,
 email VARCHAR(254) NOT NULL,
 password_fingerprint CHAR(64) NOT NULL,
 issued_at BIGINT NOT NULL,
 expires_at BIGINT NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 consumed_at BIGINT NULL,
 UNIQUE KEY otp_token (token_hash),
 KEY otp_employee_time (employee_id, issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
