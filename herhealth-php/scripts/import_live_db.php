<?php
declare(strict_types=1);

/**
 * Copies the LIVE site's data onto this PC so the local (offline) copy matches what people see online.
 *
 *   1. On the live site: cPanel → phpMyAdmin → select the database → Export → Quick → SQL → Go.
 *   2. On this PC:       php scripts/import_live_db.php C:/Users/<you>/Downloads/<exported file>.sql
 *
 * It backs up the local database first (storage/backups/), then replaces it with the live data.
 * Local admin accounts are replaced by the live ones (same e-mails and passwords as online).
 * Your local .env (database port, APP_ENV=development) is not touched, so local activity is never
 * counted on the live Impact page.
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/app/bootstrap.php';

$file = $argv[1] ?? '';
if (!is_file($file)) exit("Usage: php scripts/import_live_db.php path/to/live-export.sql\n");
$sql = (string) file_get_contents($file);
if (!preg_match('/CREATE TABLE `?articles`?/i', $sql)) exit("This file does not look like a HerHealth database export (no articles table).\n");

$pdo = Db::pdo();
$tables = array_column(Db::all('SHOW TABLES'), 'Tables_in_' . env('DB_NAME', 'herhealth'));
@mkdir(ROOT . '/storage/backups', 0775, true);
$backup = ROOT . '/storage/backups/local-before-import-' . date('Ymd-His') . '.json';
$dump = [];
foreach ($tables as $t) $dump[$t] = Db::all("SELECT * FROM `$t`");
file_put_contents($backup, json_encode($dump, JSON_UNESCAPED_UNICODE));
echo "Local backup: $backup\n";

// Remove phpMyAdmin's database-level statements so the export always lands in the local database.
$sql = preg_replace('/^\s*(CREATE DATABASE|USE)\b[^;]*;\s*$/mi', '', $sql) ?? $sql;
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tables as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);   // allow multi-statement execution of the dump
$pdo->exec($sql);
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

printf("Imported live data: %d articles (%d published), %d facilities (%d verified), %d admin account(s).\n",
    Db::val('SELECT COUNT(*) FROM articles'), Db::val("SELECT COUNT(*) FROM articles WHERE content_status = 'PUBLISHED'"),
    Db::val('SELECT COUNT(*) FROM facilities'), Db::val("SELECT COUNT(*) FROM facilities WHERE status = 'VERIFIED'"),
    Db::val('SELECT COUNT(*) FROM admin_users'));
echo "Sign in locally with your LIVE admin e-mail and password.\n";
