-- ============================================================
-- Access Control & Supervisor Approval Schema Migration
-- Safe to run multiple times (idempotent)
-- ============================================================

-- Extend users table with facility scope and department
ALTER TABLE users ADD COLUMN IF NOT EXISTS facility VARCHAR(50) DEFAULT 'main';
ALTER TABLE users ADD COLUMN IF NOT EXISTS department VARCHAR(120);

-- Access Requests table for login.php?mode=register and Settings -> Access Control
CREATE TABLE IF NOT EXISTS access_requests (
    id SERIAL PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    facility VARCHAR(50) DEFAULT 'main',
    requested_role VARCHAR(50) DEFAULT 'viewer',
    department VARCHAR(120),
    status VARCHAR(20) DEFAULT 'Pending',
    assigned_facility VARCHAR(50),
    assigned_role VARCHAR(20),
    reviewed_by VARCHAR(50),
    review_note TEXT,
    reviewed_at TIMESTAMP,
    created_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS assigned_facility VARCHAR(50);
ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS assigned_role VARCHAR(20);
ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS reviewed_by VARCHAR(50);
ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS review_note TEXT;
ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS reviewed_at TIMESTAMP;
ALTER TABLE access_requests ADD COLUMN IF NOT EXISTS created_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_access_requests_status ON access_requests(status);
CREATE INDEX IF NOT EXISTS idx_access_requests_facility ON access_requests(facility);
CREATE INDEX IF NOT EXISTS idx_access_requests_username ON access_requests(username);
