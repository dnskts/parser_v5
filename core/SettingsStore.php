<?php
/**
 * ============================================================
 * ХРАНИЛИЩЕ НАСТРОЕК (base + local overlay)
 * ============================================================
 *
 * config/settings.json — в git (пароли, API, SFTP, дефолты).
 * config/settings.local.json — НЕ в git: галки Setup, last_run,
 * interval, порядок колонок и прочие серверные runtime-поля.
 *
 * load() = deep-merge(base, local); local побеждает.
 * При первом load без local — миграция runtime-ключей из base.
 * ============================================================
 */

require_once __DIR__ . '/Utils.php';

class SettingsStore
{
    /**
     * Путь к settings.local.json рядом с base.
     *
     * @param string $basePath
     * @return string
     */
    public static function localPath($basePath)
    {
        return dirname($basePath) . DIRECTORY_SEPARATOR . 'settings.local.json';
    }

    /**
     * Читает base + local (с одноразовой миграцией).
     *
     * @param string $basePath — путь к config/settings.json
     * @return array
     */
    public static function load($basePath)
    {
        $base = self::readJsonFile($basePath);
        if ($base === null) {
            $base = array();
        }

        $localFile = self::localPath($basePath);
        if (!file_exists($localFile)) {
            self::migrateRuntimeToLocal($basePath, $base);
        }

        $local = self::readJsonFile($localFile);
        if ($local === null || empty($local)) {
            return $base;
        }

        return self::deepMerge($base, $local);
    }

    /**
     * Дописывает patch в settings.local.json (deep-merge).
     *
     * @param string $basePath
     * @param array  $patch
     * @return bool
     */
    public static function saveLocalPatch($basePath, $patch)
    {
        if (!is_array($patch) || empty($patch)) {
            return true;
        }

        $localFile = self::localPath($basePath);
        $existing = self::readJsonFile($localFile);
        if ($existing === null) {
            $existing = array();
        }

        $merged = self::deepMerge($existing, $patch);
        return self::writeJsonFile($localFile, $merged);
    }

    /**
     * Вырезает из полного массива настроек только runtime-ключи.
     *
     * @param array $settings
     * @return array
     */
    public static function extractRuntime($settings)
    {
        $out = array();
        if (!is_array($settings)) {
            return $out;
        }

        if (array_key_exists('interval', $settings)) {
            $out['interval'] = $settings['interval'];
        }
        if (array_key_exists('last_run', $settings)) {
            $out['last_run'] = $settings['last_run'];
        }
        if (array_key_exists('data_column_order', $settings)) {
            $out['data_column_order'] = $settings['data_column_order'];
        }
        if (array_key_exists('tab_order', $settings)) {
            $out['tab_order'] = $settings['tab_order'];
        }
        if (array_key_exists('api_logs_peers', $settings)) {
            $out['api_logs_peers'] = $settings['api_logs_peers'];
        }
        if (array_key_exists('api_logs_operations', $settings)) {
            $out['api_logs_operations'] = $settings['api_logs_operations'];
        }
        if (array_key_exists('api_logs_columns', $settings)) {
            $out['api_logs_columns'] = $settings['api_logs_columns'];
        }

        if (isset($settings['setup']['suppliers']) && is_array($settings['setup']['suppliers'])) {
            $out['setup'] = array('suppliers' => $settings['setup']['suppliers']);
        }

        if (isset($settings['references']['last_import'])) {
            $out['references'] = array('last_import' => $settings['references']['last_import']);
        }

        if (isset($settings['smarttravel']['pull']['last_run'])) {
            $out['smarttravel'] = array(
                'pull' => array(
                    'last_run' => $settings['smarttravel']['pull']['last_run']
                )
            );
        }

        return $out;
    }

    /**
     * Deep-merge: associative recurse, list/scalar — overlay целиком.
     *
     * @param array $base
     * @param array $overlay
     * @return array
     */
    public static function deepMerge($base, $overlay)
    {
        if (!is_array($base)) {
            $base = array();
        }
        if (!is_array($overlay)) {
            return $base;
        }

        foreach ($overlay as $key => $value) {
            if (is_array($value)
                && isset($base[$key])
                && is_array($base[$key])
                && !self::isList($value)
                && !self::isList($base[$key])
            ) {
                $base[$key] = self::deepMerge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * @param string $basePath
     * @param array  $base
     */
    private static function migrateRuntimeToLocal($basePath, $base)
    {
        $runtime = self::extractRuntime($base);
        if (empty($runtime)) {
            return;
        }
        self::writeJsonFile(self::localPath($basePath), $runtime);
    }

    /**
     * Список (0..n-1) vs ассоциативный массив.
     *
     * @param array $arr
     * @return bool
     */
    private static function isList($arr)
    {
        if ($arr === array()) {
            return true;
        }
        return array_keys($arr) === range(0, count($arr) - 1);
    }

    /**
     * @param string $path
     * @return array|null
     */
    private static function readJsonFile($path)
    {
        if (!is_string($path) || $path === '' || !file_exists($path) || !is_readable($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param string $path
     * @param array  $data
     * @return bool
     */
    private static function writeJsonFile($path, $data)
    {
        $dir = dirname($path);
        Utils::ensureDirectory($dir);

        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return false;
        }

        $ok = file_put_contents($path, $encoded, LOCK_EX) !== false;
        if ($ok) {
            Utils::ensureOwnership($path);
        }
        return $ok;
    }
}
