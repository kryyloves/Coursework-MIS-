-- Все даты считаются от текущего момента (NOW() / CURDATE()), поэтому
-- скрипт можно запускать в любой день: истекающие сроки, нарушения
-- температуры за последние 24 часа и очереди всегда будут актуальны.
-- Скрипт ОЧИЩАЕТ все таблицы и заполняет их заново.

USE med_warehouse;
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE inventory_items;
TRUNCATE TABLE inventories;
TRUNCATE TABLE alerts;
TRUNCATE TABLE measurement_logs;
TRUNCATE TABLE sensors;
TRUNCATE TABLE document_items;
TRUNCATE TABLE documents;
TRUNCATE TABLE request_items;
TRUNCATE TABLE requests;
TRUNCATE TABLE units;
TRUNCATE TABLE batches;
TRUNCATE TABLE storage_locations;
TRUNCATE TABLE medications;
TRUNCATE TABLE suppliers;
TRUNCATE TABLE employees;
TRUNCATE TABLE departments;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Отделения
INSERT INTO departments (id, name) VALUES
(1, 'Терапевтическое отделение №1'),
(2, 'Хирургическое отделение'),
(3, 'Отделение реанимации и интенсивной терапии'),
(4, 'Кардиологическое отделение'),
(5, 'Педиатрическое отделение'),
(6, 'Неврологическое отделение');

-- 2. Сотрудники
INSERT INTO employees (id, login, password_hash, full_name, role, department_id) VALUES
(1,  'admin',       SHA2(CONCAT(SHA2(CONCAT('admin',       'Иванов Иван Иванович'),       256), 'admin123'),    256), 'Иванов Иван Иванович',       'manager',          NULL),
(2,  'zavsklad',    SHA2(CONCAT(SHA2(CONCAT('zavsklad',    'Смирнов Дмитрий Олегович'),   256), 'manager2024'), 256), 'Смирнов Дмитрий Олегович',   'manager',          NULL),
(3,  'pharmacist1', SHA2(CONCAT(SHA2(CONCAT('pharmacist1', 'Петрова Мария Сергеевна'),    256), '12345'),       256), 'Петрова Мария Сергеевна',    'pharmacist',       NULL),
(4,  'pharmacist2', SHA2(CONCAT(SHA2(CONCAT('pharmacist2', 'Сидоров Алексей Петрович'),   256), '12345'),       256), 'Сидоров Алексей Петрович',   'pharmacist',       NULL),
(5,  'nurse_surg',  SHA2(CONCAT(SHA2(CONCAT('nurse_surg',  'Кузнецова Ольга Викторовна'), 256), 'nurse123'),    256), 'Кузнецова Ольга Викторовна', 'department_staff', 2),
(6,  'nurse_icu',   SHA2(CONCAT(SHA2(CONCAT('nurse_icu',   'Морозов Павел Андреевич'),    256), 'nurse123'),    256), 'Морозов Павел Андреевич',    'department_staff', 3),
(7,  'nurse_ther',  SHA2(CONCAT(SHA2(CONCAT('nurse_ther',  'Волкова Елена Игоревна'),     256), 'nurse123'),    256), 'Волкова Елена Игоревна',     'department_staff', 1),
(8,  'nurse_card',  SHA2(CONCAT(SHA2(CONCAT('nurse_card',  'Фёдорова Ирина Николаевна'),  256), 'nurse123'),    256), 'Фёдорова Ирина Николаевна',  'department_staff', 4),
(9,  'nurse_ped',   SHA2(CONCAT(SHA2(CONCAT('nurse_ped',   'Новикова Анна Сергеевна'),    256), 'nurse123'),    256), 'Новикова Анна Сергеевна',    'department_staff', 5),
(10, 'nurse_neuro', SHA2(CONCAT(SHA2(CONCAT('nurse_neuro', 'Лебедев Артём Олегович'),     256), 'nurse123'),    256), 'Лебедев Артём Олегович',     'department_staff', 6);

-- 3. Поставщики
INSERT INTO suppliers (id, name, inn, contact) VALUES
(1, 'ООО «Фармснаб»',        '7701234567', 'Москва, ул. Складская, 5; +7 495 100-20-30'),
(2, 'АО «Медимпорт»',        '7709876543', 'Москва, Варшавское ш., 41; +7 495 200-30-40'),
(3, 'ООО «Холодовая цепь»',  '5001122334', 'Химки, ул. Заводская, 12; +7 495 300-40-50'),
(4, 'ГУП «Мосмедпрепараты»', '7705554433', 'Москва, ул. Б. Серпуховская, 7; +7 495 400-50-60');

-- 4. Лекарственные средства
INSERT INTO medications (id, mnn_name, trade_name, atx_code, form, dosage) VALUES
(1,  'Амоксициллин + клавулановая кислота', 'Амоксиклав',     'J01CR02', 'таблетки',             '500 мг + 125 мг'),
(2,  'Инсулин растворимый человеческий',    'Актрапид НМ',    'A10AB01', 'раствор для инъекций', '100 МЕ/мл'),
(3,  'Морфин',                              'Морфин',         'N02AA01', 'раствор для инъекций', '10 мг/мл'),
(4,  'Ибупрофен',                           'Нурофен',        'M01AE01', 'таблетки',             '200 мг'),
(5,  'Парацетамол',                         'Панадол',        'N02BE01', 'таблетки',             '500 мг'),
(6,  'Цефтриаксон',                         'Роцефин',        'J01DD04', 'порошок для инъекций', '1 г'),
(7,  'Эноксапарин натрия',                  'Клексан',        'B01AB05', 'раствор для инъекций', '4000 анти-Ха МЕ/0,4 мл'),
(8,  'Диазепам',                            'Реланиум',       'N05BA01', 'раствор для инъекций', '5 мг/мл'),
(9,  'Эпинефрин',                           'Адреналин',      'C01CA24', 'раствор для инъекций', '1 мг/мл'),
(10, 'Натрия хлорид',                       'Натрия хлорид',  'B05XA03', 'раствор для инфузий',  '0,9 % 500 мл'),
(11, 'Инсулин гларгин',                     'Лантус',         'A10AE04', 'раствор для инъекций', '100 ЕД/мл'),
(12, 'Эпоэтин альфа',                       'Эпрекс',         'B03XA01', 'раствор для инъекций', '2000 МЕ/0,5 мл');

-- 5. Места хранения
INSERT INTO storage_locations (id, name, location_type, min_temp, max_temp, min_humidity, max_humidity, attested_until) VALUES
(1, 'Основной склад (комнатная температура)', 'room',    15.0,  25.0, 40.00, 65.00, NULL),
(2, 'Холодильник №1 (общий)',                 'fridge',   2.0,   8.0, 30.00, 70.00, DATE_ADD(CURDATE(), INTERVAL 200 DAY)),
(3, 'Холодильник №2 (инсулины)',              'fridge',   2.0,   8.0, 30.00, 70.00, DATE_ADD(CURDATE(), INTERVAL 20 DAY)),
(4, 'Морозильная камера',                     'freezer', -25.0, -15.0, 30.00, 70.00, DATE_SUB(CURDATE(), INTERVAL 10 DAY)),
(5, 'Сейф для препаратов строгого учёта',     'safe',    15.0,  25.0, 40.00, 65.00, NULL),
(6, 'Зона карантина',                         'room',    15.0,  25.0, 40.00, 65.00, NULL);

-- 6. Партии (сроки годности — относительно текущей даты)
INSERT INTO batches (id, medication_id, supplier_id, batch_number, expiry_date, total_quantity) VALUES
(1,  1,  1, 'AMX-2611-014', DATE_ADD(CURDATE(), INTERVAL 400 DAY), 60),
(2,  1,  2, 'AMX-2607-003', DATE_ADD(CURDATE(), INTERVAL 18 DAY),  30),   -- истекает через 18 дней
(3,  2,  3, 'INS-2509-099', DATE_SUB(CURDATE(), INTERVAL 20 DAY),  20),   -- срок истёк
(4,  2,  3, 'INS-2610-010', DATE_ADD(CURDATE(), INTERVAL 300 DAY), 40),
(5,  3,  4, 'MOR-2608-021', DATE_ADD(CURDATE(), INTERVAL 250 DAY), 20),
(6,  4,  1, 'IBU-2605-055', DATE_ADD(CURDATE(), INTERVAL 500 DAY), 80),
(7,  5,  1, 'PAR-2610-102', DATE_ADD(CURDATE(), INTERVAL 600 DAY), 100),
(8,  6,  2, 'CEF-2602-007', DATE_ADD(CURDATE(), INTERVAL 25 DAY),  40),   -- истекает через 25 дней
(9,  7,  2, 'ENX-2606-033', DATE_ADD(CURDATE(), INTERVAL 350 DAY), 30),
(10, 8,  4, 'DZP-2604-011', DATE_ADD(CURDATE(), INTERVAL 420 DAY), 20),
(11, 9,  2, 'ADR-2609-001', DATE_ADD(CURDATE(), INTERVAL 380 DAY), 30),
(12, 10, 1, 'NAC-2610-200', DATE_ADD(CURDATE(), INTERVAL 700 DAY), 120),
(13, 11, 3, 'GLA-2608-005', DATE_ADD(CURDATE(), INTERVAL 280 DAY), 25),
(14, 12, 3, 'EPO-2609-002', DATE_ADD(CURDATE(), INTERVAL 260 DAY), 15),   -- лежит в холодильнике с нарушением
(15, 4,  4, 'IBU-2611-077', DATE_ADD(CURDATE(), INTERVAL 540 DAY), 20);   -- часть упаковок возвращена

-- Служебная таблица чисел 1..120 (вместо WITH RECURSIVE — работает и в старых MariaDB)
DROP TEMPORARY TABLE IF EXISTS _seq;
CREATE TEMPORARY TABLE _seq (n INT PRIMARY KEY);
INSERT INTO _seq (n)
SELECT a.d * 100 + b.d * 10 + c.d + 1
FROM (SELECT 0 d UNION ALL SELECT 1) a
CROSS JOIN (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
CROSS JOIN (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) c
WHERE a.d * 100 + b.d * 10 + c.d + 1 <= 120;

-- Служебная таблица: где лежит партия и когда принята (удаляется в конце)
DROP TEMPORARY TABLE IF EXISTS _seed_batch;
CREATE TEMPORARY TABLE _seed_batch (
    batch_id    INT PRIMARY KEY,
    location_id INT,
    received_at DATETIME,
    employee_id INT
);
INSERT INTO _seed_batch VALUES
(1,  1, DATE_SUB(NOW(), INTERVAL 30 DAY)  - INTERVAL 2 HOUR, 3),
(2,  1, DATE_SUB(NOW(), INTERVAL 120 DAY) - INTERVAL 3 HOUR, 3),
(3,  3, DATE_SUB(NOW(), INTERVAL 200 DAY) - INTERVAL 1 HOUR, 4),
(4,  3, DATE_SUB(NOW(), INTERVAL 25 DAY)  - INTERVAL 4 HOUR, 4),
(5,  5, DATE_SUB(NOW(), INTERVAL 60 DAY)  - INTERVAL 2 HOUR, 3),
(6,  1, DATE_SUB(NOW(), INTERVAL 45 DAY)  - INTERVAL 5 HOUR, 3),
(7,  1, DATE_SUB(NOW(), INTERVAL 10 DAY)  - INTERVAL 3 HOUR, 4),
(8,  1, DATE_SUB(NOW(), INTERVAL 90 DAY)  - INTERVAL 2 HOUR, 3),
(9,  1, DATE_SUB(NOW(), INTERVAL 40 DAY)  - INTERVAL 1 HOUR, 4),
(10, 5, DATE_SUB(NOW(), INTERVAL 50 DAY)  - INTERVAL 2 HOUR, 3),
(11, 1, DATE_SUB(NOW(), INTERVAL 35 DAY)  - INTERVAL 4 HOUR, 4),
(12, 1, DATE_SUB(NOW(), INTERVAL 20 DAY)  - INTERVAL 2 HOUR, 3),
(13, 3, DATE_SUB(NOW(), INTERVAL 15 DAY)  - INTERVAL 3 HOUR, 4),
(14, 2, DATE_SUB(NOW(), INTERVAL 5 DAY)   - INTERVAL 2 HOUR, 3),
(15, 1, DATE_SUB(NOW(), INTERVAL 3 DAY)   - INTERVAL 1 HOUR, 4);

-- 7. Упаковки: по одной строке на каждую упаковку партии
-- Код DataMatrix: 01 + GTIN(14) + 21 + серийный номер(13)
INSERT INTO units (batch_id, location_id, data_matrix_code, status, received_at)
SELECT b.id,
       sb.location_id,
       CONCAT('01', '0460', LPAD(b.medication_id * 1000 + 17, 10, '0'),
              '21', UPPER(LEFT(MD5(CONCAT(b.batch_number, '-', seq.n)), 13))),
       'available',
       sb.received_at
FROM batches b
JOIN _seed_batch sb ON sb.batch_id = b.id
JOIN _seq seq ON seq.n <= b.total_quantity
ORDER BY b.id, seq.n;

-- 8. Документы приёмки (документ №N = приёмка партии №N)
INSERT INTO documents (id, doc_type, employee_id, department_id, supplier_id, request_id,
                       created_at, comment, mdlp_status, mdlp_attempts, mdlp_sent_at)
SELECT b.id, 'reception', sb.employee_id, NULL, b.supplier_id, NULL,
       sb.received_at,
       CONCAT('Приёмка партии ', b.batch_number, ' (', m.trade_name, ')'),
       IF(b.id = 14, 'pending', 'sent'),
       IF(b.id = 14, 0, 1),
       IF(b.id = 14, NULL, sb.received_at + INTERVAL 15 MINUTE)
FROM batches b
JOIN _seed_batch sb ON sb.batch_id = b.id
JOIN medications m ON m.id = b.medication_id
ORDER BY b.id;

INSERT INTO document_items (document_id, unit_id)
SELECT u.batch_id, u.id FROM units u ORDER BY u.id;

-- 9. Списание просроченного инсулина (12 из 20 упаковок; 8 ещё ждут списания)
INSERT INTO documents (id, doc_type, employee_id, created_at, comment, mdlp_status, mdlp_attempts, mdlp_sent_at)
VALUES (16, 'write_off', 2, DATE_SUB(NOW(), INTERVAL 18 DAY),
        'Истек срок годности: партия INS-2509-099, акт №14', 'sent', 1, DATE_SUB(NOW(), INTERVAL 18 DAY) + INTERVAL 20 MINUTE);

INSERT INTO document_items (document_id, unit_id)
SELECT 16, u.id FROM units u WHERE u.batch_id = 3 AND u.status = 'available' ORDER BY u.id LIMIT 12;
UPDATE units SET status = 'written_off'
WHERE id IN (SELECT unit_id FROM document_items WHERE document_id = 16);

-- 10. Возврат поставщику: 5 упаковок с невалидными кодами (партия IBU-2611-077)
-- Отправка в «Честный ЗНАК» завершилась ошибкой — документ в очереди
INSERT INTO documents (id, doc_type, employee_id, supplier_id, created_at, comment, mdlp_status, mdlp_attempts, mdlp_error)
VALUES (17, 'return', 4, 4, DATE_SUB(NOW(), INTERVAL 2 DAY),
        'Возврат: коды DataMatrix не прошли проверку в ГИС МТ', 'error', 3,
        'ГИС МТ: код не найден в реестре (статус EMITTED)');

INSERT INTO document_items (document_id, unit_id)
SELECT 17, u.id FROM units u WHERE u.batch_id = 15 AND u.status = 'available' ORDER BY u.id LIMIT 5;
UPDATE units SET status = 'returned', location_id = NULL
WHERE id IN (SELECT unit_id FROM document_items WHERE document_id = 17);

-- 11. Заявки отделений
INSERT INTO requests (id, department_id, employee_id, status, created_at, comment) VALUES
(1, 2, 5,  'completed',           DATE_SUB(NOW(), INTERVAL 12 DAY),  'Плановая заявка на неделю'),
(2, 1, 7,  'completed',           DATE_SUB(NOW(), INTERVAL 8 DAY),   'Регулярная заявка'),
(3, 3, 6,  'partially_completed', DATE_SUB(NOW(), INTERVAL 4 DAY),   'Срочно, для реанимации'),
(4, 4, 8,  'approved',            DATE_SUB(NOW(), INTERVAL 1 DAY),   'Плановая заявка'),
(5, 5, 9,  'new',                 DATE_SUB(NOW(), INTERVAL 2 HOUR),  'Заявка педиатрии на неделю'),
(6, 6, 10, 'new',                 DATE_SUB(NOW(), INTERVAL 5 HOUR),  'Для пациентов с судорожным синдромом'),
(7, 4, 8,  'rejected',            DATE_SUB(NOW(), INTERVAL 15 DAY),  'Отклонена: запрошенное количество превышает остаток');

INSERT INTO request_items (request_id, medication_id, quantity) VALUES
(1, 1, 10), (1, 4, 20), (1, 6, 5),
(2, 5, 30), (2, 10, 40),
(3, 3, 5),  (3, 9, 10), (3, 12, 4),
(4, 7, 6),  (4, 2, 4),
(5, 1, 15), (5, 5, 20),
(6, 8, 2),  (6, 4, 10),
(7, 11, 50);

-- 12. Накладные на отпуск
INSERT INTO documents (id, doc_type, employee_id, department_id, request_id, created_at, comment, mdlp_status, mdlp_attempts, mdlp_sent_at) VALUES
(18, 'dispense', 3, 2, 1, DATE_SUB(NOW(), INTERVAL 11 DAY), 'Накладная по заявке №1', 'sent',    1, DATE_SUB(NOW(), INTERVAL 11 DAY) + INTERVAL 30 MINUTE),
(19, 'dispense', 4, 1, 2, DATE_SUB(NOW(), INTERVAL 7 DAY),  'Накладная по заявке №2', 'sent',    1, DATE_SUB(NOW(), INTERVAL 7 DAY)  + INTERVAL 30 MINUTE),
(20, 'dispense', 3, 3, 3, DATE_SUB(NOW(), INTERVAL 3 DAY),  'Накладная по заявке №3', 'pending', 0, NULL),
(21, 'dispense', 2, 4, 4, DATE_SUB(NOW(), INTERVAL 20 HOUR),'Накладная по заявке №4', 'pending', 0, NULL);

-- Заявка 1 (хирургия): FIFO — сначала партия с ближайшим сроком
INSERT INTO document_items (document_id, unit_id)
SELECT 18, u.id FROM units u WHERE u.batch_id = 2 AND u.status = 'available' ORDER BY u.id LIMIT 10;
INSERT INTO document_items (document_id, unit_id)
SELECT 18, u.id FROM units u WHERE u.batch_id = 6 AND u.status = 'available' ORDER BY u.id LIMIT 20;
INSERT INTO document_items (document_id, unit_id)
SELECT 18, u.id FROM units u WHERE u.batch_id = 8 AND u.status = 'available' ORDER BY u.id LIMIT 5;

-- Заявка 2 (терапия)
INSERT INTO document_items (document_id, unit_id)
SELECT 19, u.id FROM units u WHERE u.batch_id = 7 AND u.status = 'available' ORDER BY u.id LIMIT 30;
INSERT INTO document_items (document_id, unit_id)
SELECT 19, u.id FROM units u WHERE u.batch_id = 12 AND u.status = 'available' ORDER BY u.id LIMIT 40;

-- Заявка 3 (реанимация): морфин и адреналин отпущены, эпоэтин — нет (в карантине)
INSERT INTO document_items (document_id, unit_id)
SELECT 20, u.id FROM units u WHERE u.batch_id = 5 AND u.status = 'available' ORDER BY u.id LIMIT 5;
INSERT INTO document_items (document_id, unit_id)
SELECT 20, u.id FROM units u WHERE u.batch_id = 11 AND u.status = 'available' ORDER BY u.id LIMIT 10;

UPDATE units SET status = 'dispensed'
WHERE id IN (SELECT unit_id FROM document_items WHERE document_id IN (18, 19, 20));

-- Накладная 21 (заявка 4) создана при одобрении, но ещё не укомплектована

-- 13. Карантин: эпоэтин из холодильника №1 после нарушения температуры
UPDATE units SET status = 'quarantine'
WHERE batch_id = 14 AND status = 'available'
ORDER BY id LIMIT 3;

-- 14. Датчики
INSERT INTO sensors (id, location_id, serial_number, calibration_due_date, is_active) VALUES
(1, 1, 'TH-ROOM-001',  DATE_ADD(CURDATE(), INTERVAL 300 DAY), 1),
(2, 2, 'TH-FRG1-001',  DATE_ADD(CURDATE(), INTERVAL 150 DAY), 1),
(3, 3, 'TH-FRG2-002',  DATE_ADD(CURDATE(), INTERVAL 10 DAY),  1),   -- поверка через 10 дней
(4, 4, 'TH-FRZ-001',   DATE_SUB(CURDATE(), INTERVAL 30 DAY),  1),   -- поверка просрочена
(5, 5, 'TH-SAFE-001',  DATE_ADD(CURDATE(), INTERVAL 200 DAY), 1),
(6, 6, 'TH-QUAR-001',  DATE_ADD(CURDATE(), INTERVAL 100 DAY), 1),
(7, 1, 'TH-ROOM-OLD',  DATE_SUB(CURDATE(), INTERVAL 5 DAY),   0);   -- выведен из эксплуатации

-- 15. Журнал измерений: каждый час за последние 72 часа
-- Нарушения: холодильник №1 — 5 и 6 часов назад (в окне 24 ч),
--            холодильник №2 — 40 часов назад (вне окна 24 ч)
INSERT INTO measurement_logs (sensor_id, temperature, humidity, recorded_at)
SELECT s.id,
       CASE
           WHEN s.id = 2 AND h.n = 5  THEN 11.4
           WHEN s.id = 2 AND h.n = 6  THEN 9.2
           WHEN s.id = 3 AND h.n = 40 THEN 9.8
           WHEN s.location_id = 2 OR s.location_id = 3 THEN ROUND(5.0 + 1.2 * SIN(h.n * 0.7 + s.id), 1)
           WHEN s.location_id = 4 THEN ROUND(-20.0 + 1.5 * SIN(h.n * 0.5 + s.id), 1)
           ELSE ROUND(20.5 + 1.0 * SIN(h.n * 0.4 + s.id), 1)
       END,
       ROUND(CASE WHEN s.location_id IN (2, 3, 4) THEN 45 ELSE 52 END + 4 * SIN(h.n * 0.3 + s.id), 1),
       DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-%d %H:00:00'), INTERVAL h.n HOUR) + INTERVAL 5 MINUTE
FROM sensors s
JOIN _seq h ON h.n <= 72
WHERE s.is_active = 1
ORDER BY h.n DESC, s.id;

-- 16. Уведомления
-- Температурные: по каждому измерению с нарушением
INSERT INTO alerts (alert_type, location_id, measurement_log_id, message, created_at, resolved_at, resolved_by)
SELECT 'temperature', sl.id, ml.id,
       CONCAT('Температура ', ml.temperature, ' °C вне диапазона ',
              sl.min_temp, '…', sl.max_temp, ' °C (', sl.name, ')'),
       ml.recorded_at + INTERVAL 1 MINUTE,
       IF(ml.recorded_at < NOW() - INTERVAL 24 HOUR, ml.recorded_at + INTERVAL 2 HOUR, NULL),
       IF(ml.recorded_at < NOW() - INTERVAL 24 HOUR, 2, NULL)
FROM measurement_logs ml
JOIN sensors s ON s.id = ml.sensor_id
JOIN storage_locations sl ON sl.id = s.location_id
WHERE ml.temperature < sl.min_temp OR ml.temperature > sl.max_temp
ORDER BY ml.recorded_at;

-- Сроки годности
INSERT INTO alerts (alert_type, batch_id, message, created_at) VALUES
('expiry', 3, 'Партия INS-2509-099 (Актрапид НМ): срок годности истёк, на складе осталось 8 упаковок', DATE_SUB(NOW(), INTERVAL 20 DAY)),
('expiry', 2, 'Партия AMX-2607-003 (Амоксиклав): срок годности истекает через 18 дней',             DATE_SUB(NOW(), INTERVAL 1 DAY)),
('expiry', 8, 'Партия CEF-2602-007 (Роцефин): срок годности истекает через 25 дней',                DATE_SUB(NOW(), INTERVAL 1 DAY));

-- Поверка датчиков
INSERT INTO alerts (alert_type, location_id, message, created_at) VALUES
('calibration', 4, 'Датчик TH-FRZ-001 (Морозильная камера): срок поверки истёк 30 дней назад', DATE_SUB(NOW(), INTERVAL 30 DAY)),
('calibration', 3, 'Датчик TH-FRG2-002 (Холодильник №2): поверка через 10 дней',              DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- 17. Инвентаризации
-- №1 — завершена (сейф), одна упаковка диазепама не найдена
-- №2 — в процессе (холодильник №2)
INSERT INTO inventories (id, employee_id, location_id, status, created_at, completed_at) VALUES
(1, 2, 5, 'completed', DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 6 DAY) + INTERVAL 2 HOUR),
(2, 3, 3, 'draft',     DATE_SUB(NOW(), INTERVAL 1 HOUR), NULL);

-- В сейфе на момент инвентаризации №1 лежали все упаковки партий 5 и 10
INSERT INTO inventory_items (inventory_id, unit_id, is_found, scanned_at)
SELECT 1, u.id, 1, DATE_SUB(NOW(), INTERVAL 6 DAY) + INTERVAL 1 HOUR
FROM units u WHERE u.batch_id IN (5, 10) ORDER BY u.id;

UPDATE inventory_items SET is_found = 0, scanned_at = NULL
WHERE inventory_id = 1
  AND unit_id = (SELECT MAX(id) FROM units WHERE batch_id = 10);

INSERT INTO inventory_items (inventory_id, unit_id, is_found, scanned_at)
SELECT 2, u.id, 0, NULL
FROM units u WHERE u.location_id = 3 AND u.status = 'available' ORDER BY u.id;

DROP TEMPORARY TABLE IF EXISTS _seed_batch;
DROP TEMPORARY TABLE IF EXISTS _seq;

-- Проверка
SELECT 'departments' AS table_name, COUNT(*) AS row_count FROM departments
UNION ALL SELECT 'employees',         COUNT(*) FROM employees
UNION ALL SELECT 'suppliers',         COUNT(*) FROM suppliers
UNION ALL SELECT 'medications',       COUNT(*) FROM medications
UNION ALL SELECT 'storage_locations', COUNT(*) FROM storage_locations
UNION ALL SELECT 'batches',           COUNT(*) FROM batches
UNION ALL SELECT 'units',             COUNT(*) FROM units
UNION ALL SELECT 'requests',          COUNT(*) FROM requests
UNION ALL SELECT 'request_items',     COUNT(*) FROM request_items
UNION ALL SELECT 'documents',         COUNT(*) FROM documents
UNION ALL SELECT 'document_items',    COUNT(*) FROM document_items
UNION ALL SELECT 'sensors',           COUNT(*) FROM sensors
UNION ALL SELECT 'measurement_logs',  COUNT(*) FROM measurement_logs
UNION ALL SELECT 'alerts',            COUNT(*) FROM alerts
UNION ALL SELECT 'inventories',       COUNT(*) FROM inventories
UNION ALL SELECT 'inventory_items',   COUNT(*) FROM inventory_items;
