-- ========================================
-- DATABASE: ComplianceLegalManagement
-- ========================================
CREATE DATABASE ComplianceLegalManagement;
USE ComplianceLegalManagement;

-- ============================
-- 1. Labor Law Compliance
-- ============================
CREATE TABLE labor_law_compliance (
    compliance_id INT AUTO_INCREMENT PRIMARY KEY,
    law_name VARCHAR(255) NOT NULL,
    description TEXT,
    compliance_status ENUM('Compliant','Non-Compliant','Pending') DEFAULT 'Pending',
    last_review_date DATE,
    responsible_person VARCHAR(100),
    notes TEXT
);

-- ============================
-- 2. Policy Documents
-- ============================
CREATE TABLE policy_documents (
    policy_id INT AUTO_INCREMENT PRIMARY KEY,
    policy_title VARCHAR(255) NOT NULL,
    description TEXT,
    version VARCHAR(50),
    effective_date DATE,
    expiry_date DATE,
    uploaded_by VARCHAR(100),
    file_path VARCHAR(255),
    status ENUM('Active','Archived') DEFAULT 'Active'
);

-- ============================
-- 3. Incident Reporting
-- ============================
CREATE TABLE incident_reports (
    incident_id INT AUTO_INCREMENT PRIMARY KEY,
    incident_type VARCHAR(100) NOT NULL,
    description TEXT,
    date_reported DATE NOT NULL,
    reported_by VARCHAR(100),
    severity ENUM('Low','Medium','High','Critical') NOT NULL,
    status ENUM('Open','In Progress','Resolved','Closed') DEFAULT 'Open',
    resolution_notes TEXT,
    related_policy INT,
    FOREIGN KEY (related_policy) REFERENCES policy_documents(policy_id) ON DELETE SET NULL
);

-- ============================
-- 4. Risk Assessment
-- ============================
CREATE TABLE risk_assessments (
    risk_id INT AUTO_INCREMENT PRIMARY KEY,
    risk_area VARCHAR(255) NOT NULL,
    description TEXT,
    likelihood ENUM('Low','Medium','High') NOT NULL,
    impact ENUM('Low','Medium','High','Critical') NOT NULL,
    mitigation_plan TEXT,
    assessed_by VARCHAR(100),
    assessment_date DATE,
    related_incident INT,
    FOREIGN KEY (related_incident) REFERENCES incident_reports(incident_id) ON DELETE SET NULL
);

-- ============================
-- 5. Audits & Reporting
-- ============================
CREATE TABLE audits (
    audit_id INT AUTO_INCREMENT PRIMARY KEY,
    audit_title VARCHAR(255) NOT NULL,
    audit_type ENUM('Internal','External'),
    audit_date DATE,
    auditor_name VARCHAR(100),
    findings TEXT,
    recommendations TEXT,
    status ENUM('Open','In Progress','Closed') DEFAULT 'Open',
    related_risk INT,
    FOREIGN KEY (related_risk) REFERENCES risk_assessments(risk_id) ON DELETE SET NULL
);

CREATE TABLE audit_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    audit_id INT NOT NULL,
    report_title VARCHAR(255),
    report_date DATE,
    file_path VARCHAR(255),
    FOREIGN KEY (audit_id) REFERENCES audits(audit_id) ON DELETE CASCADE
);