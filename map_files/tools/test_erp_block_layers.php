<?php
declare(strict_types=1);

// Synthetic map data only. No application bootstrap, database or HTTP calls.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../Repositories/StatusBlockRepository.php';
require_once __DIR__ . '/../Services/MapDataService.php';

function checkBlockLayer(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$title = 'Новая ERP: блок #158 «Тестовый регион» (добавление)';
$rows = [
    ['id' => 1, 'comment' => $title, 'zayavki_ids' => '1,2,3,4'],
    ['id' => 2, 'comment' => $title, 'zayavki_ids' => '4'],
    ['id' => 3, 'comment' => 'Новая ERP: блок #123456 «Тест #123»', 'zayavki_ids' => '5'],
    ['id' => 4, 'comment' => 'ERP: блок #7 «A & B»', 'color' => '#fda', 'zayavki_ids' => '6'],
    ['id' => 5, 'title' => 'ERP: блок #1000 «Тест»', 'comment' => '#a1B2c3', 'zayavki_ids' => '7'],
    ['id' => 6, 'comment' => 'Запад #123', 'zayavki_ids' => '8'],
    ['id' => 7, 'comment' => '#00aBcD Восток', 'zayavki_ids' => '9'],
    ['id' => 8, 'comment' => 'Без цвета', 'zayavki_ids' => '10'],
    ['id' => 9, 'comment' => 'Новая ERP: блок #159 «В рейсе»', 'zayavki_ids' => '11'],
];
$db = new class($rows) {
    public function __construct(private array $rows) {}
    public function query(string $sql): self
    {
        if (!str_contains($sql, 'FROM status_blocks') || !str_contains($sql, 'ORDER BY id ASC')) {
            throw new LogicException('Expected available blocks in ascending ID order');
        }
        return $this;
    }
    public function fetchAll(int $mode): array { return $this->rows; }
};
$blocks = new class($db) extends StatusBlockRepository {
    public function fetchOverdueBlocks(): array { return []; }
};
$flights = new class {
    public function fetchStatusesForActual(): array
    {
        return [['id' => 20, 'status' => 'planned_route', 'zayavki_ids' => '3,11']];
    }
};
$feo = new class {
    public function fetchPointsWithCoords(): array
    {
        // Same address and recipient: only the layer or flight can separate these points.
        return array_map(static fn(int $id): array => [
            'zayavka_id' => $id, 'mno_sh' => 92, 'mno_d' => 55, 'mass_brutto' => 0.1,
        ], range(1, 11));
    }
};

$map = (new MapDataService($flights, $blocks, $feo, [], ['planned_route' => 'План']))->build();
$layers = $map['customLayers'];
$groups = [];
foreach ($map['processedGroups'] as $group) {
    foreach ($group['points'] as $point) {
        $groups[$point['zayavka_id']] = $group;
    }
}
checkBlockLayer(count($groups) === 11, 'No requests lost at shared coordinates');
$first = $groups[1]['custom_layer'];
$second = $groups[4]['custom_layer'];
checkBlockLayer($layers[$first] === ['name' => $title, 'color' => '#000000'], '#158 stays in the full title');
checkBlockLayer($first !== $second && $layers[$second]['name'] === $title
    && $groups[1]['count'] === 2 && $groups[4]['count'] === 1,
    'Equal titles remain independent and the newest block wins for a repeated request');
checkBlockLayer($layers[$groups[5]['custom_layer']] === ['name' => $rows[2]['comment'], 'color' => '#000000'],
    'Six-digit ERP numbers and quoted numbers are text');
checkBlockLayer($layers[$groups[6]['custom_layer']] === ['name' => $rows[3]['comment'], 'color' => '#FDA']
    && $layers[$groups[7]['custom_layer']] === ['name' => $rows[4]['title'], 'color' => '#A1B2C3'],
    'Short and long identifiers work with dedicated color and title columns');
checkBlockLayer($layers['Запад']['color'] === '#123' && $layers['Восток']['color'] === '#00ABCD'
    && $groups[10]['custom_layer'] === null && $map['hasDefault'],
    'Legacy short and long colors and the default layer still work');
checkBlockLayer($groups[3]['flight_id'] === 20 && $groups[11]['custom_layer'] === null
    && count($layers) === 7, 'Flight membership wins and an empty block has no checkbox');
