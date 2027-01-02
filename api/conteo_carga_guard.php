<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../src/Security/ConteoGuard.php';

use WMS\Security\ConteoGuard;

function guardCargaPlantilla(PDO $pdo, int $plantillaId): array
{
    return ConteoGuard::assertPuedeCargar($pdo, $plantillaId);
}