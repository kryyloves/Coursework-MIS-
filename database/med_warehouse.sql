DROP DATABASE IF EXISTS med_warehouse;
CREATE DATABASE med_warehouse
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE med_warehouse;

-- Отделения стационара
CREATE TABLE departments (
    id   INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    CONSTRAINT uq_departments_name UNIQUE (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Сотрудники
CREATE TABLE employees (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    login         VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(150) NOT NULL,
    role ENUM('manager','pharmacist','department_staff') NOT NULL DEFAULT 'pharmacist',
    department_id INT NULL,
    last_login    DATETIME NULL,
    CONSTRAINT fk_emp_department FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Поставщики
CREATE TABLE suppliers (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    name    VARCHAR(200) NOT NULL,
    inn     VARCHAR(12)  NULL UNIQUE,
    contact VARCHAR(200) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Лекарственные средства
CREATE TABLE medications (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    mnn_name   VARCHAR(150) NOT NULL,
    trade_name VARCHAR(150),
    atx_code   VARCHAR(10),
    form       VARCHAR(50) NOT NULL,
    dosage     VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Места хранения
CREATE TABLE storage_locations (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(100) NOT NULL,
    location_type  ENUM('room','fridge','freezer','safe') NOT NULL,
    min_temp       DECIMAL(4,1),
    max_temp       DECIMAL(4,1),
    min_humidity   DECIMAL(5,2),
    max_humidity   DECIMAL(5,2),
    attested_until DATE NULL,
    CONSTRAINT chk_loc_temp CHECK (min_temp IS NULL OR max_temp IS NULL OR min_temp <= max_temp),
    CONSTRAINT chk_loc_hum  CHECK (min_humidity IS NULL OR max_humidity IS NULL
                                   OR (min_humidity <= max_humidity
                                       AND min_humidity >= 0 AND max_humidity <= 100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Партии ЛС
CREATE TABLE batches (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    medication_id  INT NOT NULL,
    supplier_id    INT NULL,
    batch_number   VARCHAR(50) NOT NULL,
    expiry_date    DATE NOT NULL,
    total_quantity INT NOT NULL,
    INDEX idx_batches_expiry (expiry_date),
    CONSTRAINT uq_batches_med_number UNIQUE (medication_id, batch_number),
    CONSTRAINT chk_batches_qty CHECK (total_quantity > 0),
    CONSTRAINT fk_batches_med FOREIGN KEY (medication_id)
        REFERENCES medications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_batches_supplier FOREIGN KEY (supplier_id)
        REFERENCES suppliers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Упаковки ЛС (одна строка = одна упаковка с кодом DataMatrix)
CREATE TABLE units (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    batch_id         INT NOT NULL,
    location_id      INT NULL,
    data_matrix_code VARCHAR(100) NOT NULL UNIQUE,
    status ENUM('available','quarantine','dispensed','written_off','returned')
        NOT NULL DEFAULT 'available',
    received_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_units_status (status),
    INDEX idx_units_location (location_id),
    CONSTRAINT fk_units_batch FOREIGN KEY (batch_id)
        REFERENCES batches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_units_location FOREIGN KEY (location_id)
        REFERENCES storage_locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Заявки отделений

CREATE TABLE requests (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    employee_id   INT NOT NULL,
    status ENUM('new','approved','rejected','partially_completed','completed')
        NOT NULL DEFAULT 'new',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    comment       TEXT,
    INDEX idx_req_status (status),
    CONSTRAINT fk_req_dept FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_req_emp FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE request_items (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    request_id    INT NOT NULL,
    medication_id INT NOT NULL,
    quantity      INT NOT NULL,
    CONSTRAINT uq_ri_req_med UNIQUE (request_id, medication_id),
    CONSTRAINT chk_ri_qty CHECK (quantity > 0),
    CONSTRAINT fk_ri_req FOREIGN KEY (request_id)
        REFERENCES requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_ri_med FOREIGN KEY (medication_id)
        REFERENCES medications(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Документы движения

CREATE TABLE documents (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    doc_type      ENUM('reception','dispense','write_off','return') NOT NULL,
    employee_id   INT NOT NULL,
    department_id INT NULL,
    supplier_id   INT NULL,
    request_id    INT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    comment       TEXT,
    mdlp_status   ENUM('pending','sent','error') NOT NULL DEFAULT 'pending',
    mdlp_attempts INT NOT NULL DEFAULT 0,
    mdlp_sent_at  DATETIME NULL,
    mdlp_error    VARCHAR(255) NULL,
    INDEX idx_docs_type_date (doc_type, created_at),
    INDEX idx_docs_mdlp (mdlp_status),
    CONSTRAINT chk_docs_dispense CHECK (doc_type <> 'dispense' OR department_id IS NOT NULL),
    CONSTRAINT chk_docs_return   CHECK (doc_type <> 'return'   OR supplier_id   IS NOT NULL),
    CONSTRAINT fk_docs_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE RESTRICT,
    CONSTRAINT fk_docs_department FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_docs_supplier FOREIGN KEY (supplier_id)
        REFERENCES suppliers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_docs_request FOREIGN KEY (request_id)
        REFERENCES requests(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_items (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    unit_id     INT NOT NULL,
    UNIQUE KEY uq_doc_unit (document_id, unit_id),
    CONSTRAINT fk_di_doc FOREIGN KEY (document_id)
        REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_di_unit FOREIGN KEY (unit_id)
        REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Мониторинг условий хранения

CREATE TABLE sensors (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    location_id          INT NOT NULL,
    serial_number        VARCHAR(50) NOT NULL UNIQUE,
    calibration_due_date DATE NOT NULL,
    is_active            TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_sensors_location FOREIGN KEY (location_id)
        REFERENCES storage_locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE measurement_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    sensor_id   INT NOT NULL,
    temperature DECIMAL(4,1) NOT NULL,
    humidity    DECIMAL(5,2) NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ml_sensor_time (sensor_id, recorded_at),
    CONSTRAINT fk_ml_sensor FOREIGN KEY (sensor_id)
        REFERENCES sensors(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Уведомления о нарушениях условий хранения и сроков годности
CREATE TABLE alerts (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    alert_type         ENUM('temperature','humidity','expiry','calibration') NOT NULL,
    location_id        INT NULL,
    measurement_log_id INT NULL,
    batch_id           INT NULL,
    message            VARCHAR(255) NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at        DATETIME NULL,
    resolved_by        INT NULL,
    INDEX idx_alerts_open (resolved_at),
    CONSTRAINT fk_alerts_location FOREIGN KEY (location_id)
        REFERENCES storage_locations(id) ON DELETE RESTRICT,
    CONSTRAINT fk_alerts_log FOREIGN KEY (measurement_log_id)
        REFERENCES measurement_logs(id) ON DELETE RESTRICT,
    CONSTRAINT fk_alerts_batch FOREIGN KEY (batch_id)
        REFERENCES batches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_alerts_employee FOREIGN KEY (resolved_by)
        REFERENCES employees(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Инвентаризация

CREATE TABLE inventories (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    employee_id  INT NOT NULL,
    location_id  INT NOT NULL,
    status       ENUM('draft','completed') NOT NULL DEFAULT 'draft',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    CONSTRAINT fk_inv_emp FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE RESTRICT,
    CONSTRAINT fk_inv_loc FOREIGN KEY (location_id)
        REFERENCES storage_locations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_items (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    inventory_id INT NOT NULL,
    unit_id      INT NOT NULL,
    is_found     TINYINT(1) NOT NULL DEFAULT 0,
    scanned_at   DATETIME NULL,
    CONSTRAINT uq_ii_inv_unit UNIQUE (inventory_id, unit_id),
    CONSTRAINT fk_ii_inv FOREIGN KEY (inventory_id)
        REFERENCES inventories(id) ON DELETE CASCADE,
    CONSTRAINT fk_ii_unit FOREIGN KEY (unit_id)
        REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
