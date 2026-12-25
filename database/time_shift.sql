SET @d1 = TIMESTAMPDIFF(SECOND,
                        (SELECT MAX(recorded_at) FROM measurement_logs),
                        NOW());
UPDATE measurement_logs
   SET recorded_at = recorded_at + INTERVAL @d1 SECOND;

SET @d2 = TIMESTAMPDIFF(SECOND,
                        (SELECT MAX(created_at) FROM documents),
                        NOW());
UPDATE documents
   SET created_at = created_at + INTERVAL @d2 SECOND;

SET @id1 = (SELECT b.id
            FROM batches b
            JOIN units u ON u.batch_id = b.id AND u.status = 'available'
            GROUP BY b.id
            ORDER BY b.expiry_date DESC
            LIMIT 1);

SET @id2 = (SELECT b.id
            FROM batches b
            JOIN units u ON u.batch_id = b.id AND u.status = 'available'
            WHERE b.id <> @id1
            GROUP BY b.id
            ORDER BY b.expiry_date DESC
            LIMIT 1);

UPDATE batches SET expiry_date = CURDATE() + INTERVAL 14 DAY WHERE id = @id1;
UPDATE batches SET expiry_date = CURDATE() - INTERVAL 5  DAY WHERE id = @id2;

SET @request_id = (SELECT id
                   FROM requests
                   WHERE status IN ('approved', 'partially_completed')
                   LIMIT 1);

SELECT 'measurement_logs' AS tbl, MIN(recorded_at) AS min_t, MAX(recorded_at) AS max_t FROM measurement_logs
UNION ALL
SELECT 'documents', MIN(created_at), MAX(created_at) FROM documents
UNION ALL
SELECT 'batches (истекает)', MIN(expiry_date), MAX(expiry_date) FROM batches
     WHERE expiry_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY
UNION ALL
SELECT 'batches (просрочено)', MIN(expiry_date), MAX(expiry_date) FROM batches
     WHERE expiry_date < CURDATE();