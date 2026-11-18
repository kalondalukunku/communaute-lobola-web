<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', __DIR__ . DIRECTORY_SEPARATOR);
define('APP_PATH', BASE_PATH . 'app' . DIRECTORY_SEPARATOR);
define('CONFIG_PATH', BASE_PATH . 'config' . DIRECTORY_SEPARATOR);

require_once CONFIG_PATH . 'config.php';
require_once APP_PATH . 'core/Database.php';

function schemaDefinitionsFromFile(string $path): array
{
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException("Impossible de lire le schéma de référence : $path");
    }

    $pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:`([^`]+)`|([A-Za-z0-9_]+))\s*\((.*?)\)\s*ENGINE\s*=\s*([^;\'"]+)(?:;|(?=[\'"])|$)/is';
    preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);

    $definitions = [];
    foreach ($matches as $match) {
        $table = $match[1] !== '' ? $match[1] : $match[2];
        $definitions[$table] = [
            'sql' => trim($match[0], " \t\n\r\0\x0B;"),
            'body' => $match[3],
        ];
    }

    return $definitions;
}

function splitSchemaItems(string $definition): array
{
    $items = [];
    $current = '';
    $depth = 0;
    $quote = null;
    $length = strlen($definition);

    for ($index = 0; $index < $length; $index++) {
        $character = $definition[$index];

        if ($quote !== null) {
            $current .= $character;
            if ($character === '\\' && $index + 1 < $length) {
                $current .= $definition[++$index];
                continue;
            }
            if ($character === $quote) {
                $quote = null;
            }
            continue;
        }

        if ($character === "'" || $character === '"' || $character === '`') {
            $quote = $character;
            $current .= $character;
            continue;
        }

        if ($character === '(') {
            $depth++;
        } elseif ($character === ')') {
            $depth--;
        } elseif ($character === ',' && $depth === 0) {
            $items[] = trim($current);
            $current = '';
            continue;
        }

        $current .= $character;
    }

    if (trim($current) !== '') {
        $items[] = trim($current);
    }

    return $items;
}

function schemaColumns(string $body): array
{
    $columns = [];
    foreach (splitSchemaItems($body) as $item) {
        if (preg_match('/^`([^`]+)`\s+(.+)$/s', $item, $match)) {
            $columns[$match[1]] = $match[2];
        }
    }

    return $columns;
}

function quoteIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

try {
    $database = Database::getConnection();
    $sourceFiles = glob(BASE_PATH . 'database_*.sql') ?: [];
    if (!$sourceFiles) {
        throw new RuntimeException('Aucun fichier database_*.sql de référence trouvé.');
    }

    $schemaSources = [
        $sourceFiles[0],
        APP_PATH . 'models' . DIRECTORY_SEPARATOR . 'Pensee.php',
    ];
    $expectedTables = [];
    foreach ($schemaSources as $sourceFile) {
        foreach (schemaDefinitionsFromFile($sourceFile) as $table => $definition) {
            if (isset($expectedTables[$table])) {
                throw new RuntimeException("Schéma de référence défini plusieurs fois pour la table $table.");
            }
            $expectedTables[$table] = $definition;
        }
    }

    $expectedTables['appels'] = [
        'sql' => "CREATE TABLE `appels` (
            `appel_id` TINYINT UNSIGNED NOT NULL,
            `is_live` TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`appel_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        'body' => "
            `appel_id` TINYINT UNSIGNED NOT NULL,
            `is_live` TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`appel_id`)
        ",
    ];

    if (!$expectedTables) {
        throw new RuntimeException('Aucune définition de table trouvée dans les sources de schéma.');
    }

    $tableQuery = $database->prepare(
        'SELECT TABLE_NAME FROM information_schema.tables
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\''
    );
    $tableQuery->execute();
    $existingTables = array_fill_keys($tableQuery->fetchAll(PDO::FETCH_COLUMN), true);

    $apply = in_array('--apply', $argv, true);
    $changes = 0;

    echo 'Base MySQL : ' . $database->query('SELECT DATABASE()')->fetchColumn() . PHP_EOL;
    echo $apply ? "Mode : application des ajouts\n" : "Mode : simulation (aucune modification). Utilisez --apply pour appliquer.\n";

    foreach ($expectedTables as $table => $definition) {
        $quotedTable = quoteIdentifier($table);

        if (!isset($existingTables[$table])) {
            echo "[TABLE] absente : $table" . PHP_EOL;
            if ($apply) {
                $database->exec($definition['sql']);
                echo "  créée." . PHP_EOL;
            }
            $changes++;
            continue;
        }

        $columnQuery = $database->prepare(
            'SELECT COLUMN_NAME FROM information_schema.columns
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
        );
        $columnQuery->execute(['table_name' => $table]);
        $existingColumns = array_fill_keys($columnQuery->fetchAll(PDO::FETCH_COLUMN), true);

        foreach (schemaColumns($definition['body']) as $column => $columnDefinition) {
            if (isset($existingColumns[$column])) {
                continue;
            }

            echo "[COLONNE] absente : $table.$column" . PHP_EOL;
            if ($apply) {
                $database->exec(
                    'ALTER TABLE ' . $quotedTable . ' ADD COLUMN '
                    . quoteIdentifier($column) . ' ' . $columnDefinition
                );
                echo "  créée." . PHP_EOL;
            }
            $changes++;
        }
    }

    if ($changes === 0) {
        echo "Schéma conforme aux définitions de référence." . PHP_EOL;
    } elseif (!$apply) {
        echo "$changes ajout(s) à appliquer." . PHP_EOL;
    } else {
        echo "$changes ajout(s) appliqué(s)." . PHP_EOL;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec de synchronisation du schéma : ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
