-- Activity Log, skema. Idempoten (MySQL/MariaDB). DDL commit sendiri-sendiri.
-- Jalankan SEBELUM kode yang mengisi action/changes. Kolom dan data logs lama tidak diubah.
SET @al_ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'logs' AND column_name = 'action'), 'SELECT 1', 'ALTER TABLE logs ADD COLUMN `action` varchar(30) DEFAULT NULL');
PREPARE al_stmt FROM @al_ddl; EXECUTE al_stmt; DEALLOCATE PREPARE al_stmt;
SET @al_ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'logs' AND column_name = 'ref_no'), 'SELECT 1', 'ALTER TABLE logs ADD COLUMN ref_no varchar(100) DEFAULT NULL');
PREPARE al_stmt FROM @al_ddl; EXECUTE al_stmt; DEALLOCATE PREPARE al_stmt;
SET @al_ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'logs' AND column_name = 'changes'), 'SELECT 1', 'ALTER TABLE logs ADD COLUMN `changes` mediumtext DEFAULT NULL');
PREPARE al_stmt FROM @al_ddl; EXECUTE al_stmt; DEALLOCATE PREPARE al_stmt;
SET @al_ddl = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'logs' AND index_name = 'idx_logs_action_created'), 'SELECT 1', 'ALTER TABLE logs ADD INDEX idx_logs_action_created (`action`, created_at)');
PREPARE al_stmt FROM @al_ddl; EXECUTE al_stmt; DEALLOCATE PREPARE al_stmt;
SET @al_ddl = IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'logs' AND index_name = 'idx_logs_user_created'), 'SELECT 1', 'ALTER TABLE logs ADD INDEX idx_logs_user_created (created_by, created_at)');
PREPARE al_stmt FROM @al_ddl; EXECUTE al_stmt; DEALLOCATE PREPARE al_stmt;

-- Semua dokumen yang terkena satu aksi (termasuk dokumen utama). Charset sama dengan logs.
CREATE TABLE IF NOT EXISTS log_refs (
    log_id varchar(50) NOT NULL,
    ref_table varchar(64) NOT NULL,
    ref_id varchar(100) NOT NULL,
    ref_no varchar(100) DEFAULT NULL,
    PRIMARY KEY (log_id, ref_table, ref_id),
    KEY idx_log_refs_ref_no (ref_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
