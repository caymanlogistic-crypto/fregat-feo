<?php
class StatusBlockRepository
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function fetchAvailableBlocks()
    {
        try {
            // Some schemas have a dedicated title, others use comment (available.php).
            // Newer block id must win for duplicate requests.
            $stmt = $this->pdo->query("SELECT * FROM status_blocks WHERE status_type = 'dostupno' ORDER BY id ASC");
            if (!$stmt) {
                mapError('StatusBlockRepository query returned false');
                return [];
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                return [];
            }

            foreach ($rows as &$row) {
                if (!is_array($row)) {
                    continue;
                }

                $row['block_id'] = (int)($row['id'] ?? 0);

                $nameCandidates = [
                    $row['name'] ?? null,
                    $row['nazvanie'] ?? null,
                    $row['title'] ?? null,
                    $row['block_name'] ?? null,
                ];
                $blockName = '';
                foreach ($nameCandidates as $candidate) {
                    $candidate = trim((string)$candidate);
                    if ($candidate !== '') {
                        $blockName = $candidate;
                        break;
                    }
                }

                // An ERP title is plain text, including its #number and any quoted text.
                // Only legacy comments embed a layer name and a hexadecimal color.
                $comment = trim((string)($row['comment'] ?? ''));
                $commentColor = '';
                $commentName = '';
                $erpComment = self::isErpBlockTitle($comment);
                if ($erpComment) {
                    $commentName = $comment;
                } elseif ($comment !== '' && preg_match('/#[0-9A-Fa-f]{6}\b|#[0-9A-Fa-f]{3}\b/', $comment, $match, PREG_OFFSET_CAPTURE)) {
                    $commentColor = strtoupper((string)$match[0][0]);
                    $offset = (int)$match[0][1];
                    $before = trim(substr($comment, 0, $offset));
                    $after = trim(substr($comment, $offset + strlen($commentColor)));
                    $commentName = trim($before !== '' ? $before : $after, " \t\n\r\0\x0B|-–—:;");
                }

                if ($blockName === '') {
                    $blockName = $commentName;
                }

                $colorCandidates = [
                    $row['color'] ?? null,
                    $row['custom_color'] ?? null,
                    $row['marker_color'] ?? null,
                    $row['layer_color'] ?? null,
                    $commentColor,
                ];
                $blockColor = '';
                foreach ($colorCandidates as $candidate) {
                    $candidate = trim((string)$candidate);
                    if (preg_match('/^#[0-9A-Fa-f]{6}$|^#[0-9A-Fa-f]{3}$/', $candidate)) {
                        $blockColor = strtoupper($candidate);
                        break;
                    }
                }

                $row['block_name'] = $blockName;
                $row['block_color'] = $blockColor !== '' ? $blockColor : '#000000';

                // Distinct imports can share a title. Keep legacy layers grouped by name.
                $row['layer_key'] = ($erpComment || self::isErpBlockTitle($blockName)) && $row['block_id'] > 0
                    ? 'erp-block:' . $row['block_id']
                    : $blockName;
            }
            unset($row);

            return $rows;
        } catch (Throwable $e) {
            mapError('StatusBlockRepository query failed', ['error' => $e->getMessage()]);
            return [];
        }
    }

    private static function isErpBlockTitle(string $title): bool
    {
        return preg_match('/\bERP\b.*?\bблок\s*[#№]\s*[0-9]+/iu', $title) === 1;
    }

    public function fetchOverdueBlocks()
    {
        try {
            $table = $this->pdo->query("SHOW TABLES LIKE 'overdue_blocks'");
            if (!$table || !$table->fetchColumn()) {
                return [];
            }

            $collectDateColumn = $this->pdo->query("SHOW COLUMNS FROM overdue_blocks LIKE 'collect_by_date'");
            $collectDateSelect = $collectDateColumn && $collectDateColumn->fetchColumn()
                ? 'collect_by_date'
                : 'NULL AS collect_by_date';

            $stmt = $this->pdo->query(
                "SELECT id, name, {$collectDateSelect}, zayavki_count, total_mass_tonn, zayavki_ids, created_at FROM overdue_blocks ORDER BY id ASC"
            );
            if (!$stmt) {
                mapError('StatusBlockRepository overdue query returned false');
                return [];
            }

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            mapError('StatusBlockRepository overdue query failed', ['error' => $e->getMessage()]);
            return [];
        }
    }
}
