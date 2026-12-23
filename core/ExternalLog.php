<?php
/**
 * ============================================================
 * ЖУРНАЛ ВНЕШНИХ ОБРАЩЕНИЙ
 * ============================================================
 *
 * Единая запись всех обменов с внешними сервисами:
 * 1С, поставщики, входящие уведомления.
 *
 * Страница «Логи API» читает только этот журнал (плюс старые
 * записи api_send.log для истории). Новый поставщик или способ
 * связи пишет сюда же — таблица логов не меняется.
 *
 * Файл: logs/api_ext.log (JSON Lines).
 * ============================================================
 */

require_once __DIR__ . '/Utils.php';

class ExternalLog
{
    /** @var string Путь к api_ext.log */
    private $logFile;

    /** @var string|null Путь к старому api_send.log */
    private $legacyFile;

    /** @var bool Права уже выставлялись в этом запросе */
    private $ownershipChecked = false;

    /**
     * @param string      $logFile    — путь к api_ext.log
     * @param string|null $legacyFile — путь к api_send.log или null
     */
    public function __construct($logFile, $legacyFile = null)
    {
        $this->logFile = $logFile;
        $this->legacyFile = $legacyFile;
        Utils::ensureDirectory(dirname($logFile));
    }

    /**
     * Журнал по умолчанию в logs/ проекта.
     *
     * @return ExternalLog
     */
    public static function createDefault()
    {
        $root = defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__);
        return new self(
            $root . '/logs/api_ext.log',
            $root . '/logs/api_send.log'
        );
    }

    /**
     * Пишет одну запись. Недостающие поля дополняются.
     *
     * @param array $entry
     * @return void
     */
    public function write($entry)
    {
        if (!is_array($entry)) {
            return;
        }

        $row = $this->normalize($entry);
        $row['tech'] = $this->formatTech($row);

        $isNew = !file_exists($this->logFile);
        $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);

        if ($isNew || !$this->ownershipChecked) {
            $this->ownershipChecked = true;
            Utils::ensureOwnership($this->logFile);
        }
    }

    /**
     * Последние записи для страницы: новый журнал + старая история 1С.
     *
     * @param int $limit
     * @return array
     */
    public function getDisplayEntries($limit = 500)
    {
        $limit = (int)$limit;
        if ($limit < 1) {
            $limit = 500;
        }

        $current = $this->readJsonLines($this->logFile, $limit);
        $legacy = $this->readLegacyEntries($limit);

        if (empty($current)) {
            $merged = $legacy;
        } else {
            $oldestCurrent = $current[count($current) - 1]['timestamp'];
            $merged = $current;
            foreach ($legacy as $old) {
                if (!isset($old['timestamp']) || $old['timestamp'] < $oldestCurrent) {
                    $merged[] = $old;
                }
            }
        }

        usort($merged, array($this, 'compareTimestampDesc'));
        if (count($merged) > $limit) {
            $merged = array_slice($merged, 0, $limit);
        }

        $out = array();
        foreach ($merged as $entry) {
            $out[] = $this->decorate($entry);
        }
        return $out;
    }

    /**
     * Галки фильтров: контрагенты и операции.
     *
     * @param array $entries       — уже подготовленные записи
     * @param array $parserNames   — folder => человекочитаемое имя
     * @return array peers, operations
     */
    public function collectFilters($entries, $parserNames)
    {
        $peers = array();
        $peers['1c'] = '1С';

        if (is_array($parserNames)) {
            foreach ($parserNames as $folder => $name) {
                $folder = (string)$folder;
                if ($folder === '') {
                    continue;
                }
                $peers[$folder] = ($name !== '' ? (string)$name : $folder);
            }
        }

        $operations = array();
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                $peer = isset($entry['peer']) ? (string)$entry['peer'] : '';
                if ($peer !== '' && !isset($peers[$peer])) {
                    $peers[$peer] = !empty($entry['peer_name'])
                        ? (string)$entry['peer_name']
                        : $peer;
                }
                $op = isset($entry['operation']) ? (string)$entry['operation'] : '';
                if ($op !== '' && !isset($operations[$op])) {
                    $operations[$op] = $this->labelOperation($op);
                }
            }
        }

        $peerList = array();
        foreach ($peers as $id => $label) {
            $peerList[] = array('id' => $id, 'label' => $label);
        }
        $opList = array();
        foreach ($operations as $id => $label) {
            $opList[] = array('id' => $id, 'label' => $label);
        }

        return array('peers' => $peerList, 'operations' => $opList);
    }

    /**
     * Очищает новый журнал и старый api_send.log.
     *
     * @return void
     */
    public function clear()
    {
        file_put_contents($this->logFile, '');
        Utils::ensureOwnership($this->logFile);
        if ($this->legacyFile !== null && file_exists($this->legacyFile)) {
            file_put_contents($this->legacyFile, '');
        }
    }

    /**
     * Убирает логин и пароль из URL.
     *
     * @param string $url
     * @return string
     */
    public static function stripUrlAuth($url)
    {
        $url = (string)$url;
        return preg_replace('#(://)([^/@]+)@#', '$1', $url);
    }

    /**
     * Код поставщика из локальной папки input/{folder}.
     *
     * @param string $localPath
     * @return string
     */
    public static function peerFromLocalPath($localPath)
    {
        $localPath = str_replace('\\', '/', (string)$localPath);
        $localPath = rtrim($localPath, '/');
        $base = basename($localPath);
        return $base !== '' ? $base : 'supplier';
    }

    /**
     * @param array $a
     * @param array $b
     * @return int
     */
    public function compareTimestampDesc($a, $b)
    {
        $ta = isset($a['timestamp']) ? (string)$a['timestamp'] : '';
        $tb = isset($b['timestamp']) ? (string)$b['timestamp'] : '';
        if ($ta === $tb) {
            return 0;
        }
        return ($ta < $tb) ? 1 : -1;
    }

    /**
     * @param array $entry
     * @return array
     */
    private function normalize($entry)
    {
        $defaults = array(
            'timestamp'  => date('Y-m-d H:i:s'),
            'direction'  => 'out',
            'peer'       => '',
            'peer_name'  => '',
            'transport'  => '',
            'operation'  => '',
            'status'     => '',
            'http_code'  => null,
            'file'       => '',
            'json_file'  => '',
            'source_xml' => '',
            'invoice'    => '',
            'message'    => '',
            'response'   => '',
            'url'        => '',
            'errno'      => null,
            'error'      => '',
            'duration'   => null,
            'bytes'      => null,
            'attempt'    => null
        );
        $row = array_merge($defaults, $entry);
        $row['url'] = self::stripUrlAuth(isset($row['url']) ? $row['url'] : '');
        $row['response'] = $this->truncate(isset($row['response']) ? $row['response'] : '', 1000);
        $row['status'] = strtoupper((string)$row['status']);
        return $row;
    }

    /**
     * @param array $row
     * @return string
     */
    private function formatTech($row)
    {
        $parts = array();
        $parts[] = $row['direction'];
        $parts[] = $row['peer'];
        $parts[] = $row['transport'];
        $parts[] = $row['operation'];
        $parts[] = $row['status'];
        if ($row['http_code'] !== null && $row['http_code'] !== '') {
            $parts[] = 'HTTP ' . $row['http_code'];
        }
        if ($row['duration'] !== null && $row['duration'] !== '') {
            $parts[] = round((float)$row['duration'], 3) . 's';
        }
        if ($row['url'] !== '') {
            $parts[] = 'url=' . $row['url'];
        }
        if ($row['json_file'] !== '') {
            $parts[] = 'json=' . $row['json_file'];
        }
        if ($row['file'] !== '') {
            $parts[] = 'file=' . $row['file'];
        }
        if ($row['source_xml'] !== '') {
            $parts[] = 'src=' . $row['source_xml'];
        }
        if ($row['invoice'] !== '') {
            $parts[] = 'invoice=' . $row['invoice'];
        }
        if ($row['bytes'] !== null && $row['bytes'] !== '') {
            $parts[] = 'bytes=' . $row['bytes'];
        }
        if ($row['errno'] !== null && $row['errno'] !== '') {
            $parts[] = 'errno=' . $row['errno'];
        }
        if ($row['error'] !== '') {
            $parts[] = 'error=' . $row['error'];
        }
        if ($row['attempt'] !== null && $row['attempt'] !== '') {
            $parts[] = 'attempt=' . $row['attempt'];
        }
        return implode(' | ', $parts);
    }

    /**
     * Добавляет русские подписи для таблицы.
     *
     * @param array $entry
     * @return array
     */
    private function decorate($entry)
    {
        $entry = $this->normalize($entry);
        if ($entry['direction'] === 'out'
            && $entry['peer'] === '1c'
            && $entry['operation'] === 'POST'
            && ($entry['status'] === 'OK' || $entry['status'] === 'ERROR')
        ) {
            $entry['direction'] = 'reply';
        }
        if (empty($entry['tech'])) {
            $entry['tech'] = $this->formatTech($entry);
        }
        $entry['direction_label'] = $this->labelDirection($entry['direction']);
        $entry['transport_label'] = $this->labelTransport($entry['transport']);
        $entry['operation_label'] = $this->labelOperation($entry['operation']);
        $entry['status_label'] = $this->labelStatus($entry['status']);
        if ($entry['peer_name'] === '') {
            $entry['peer_name'] = ($entry['peer'] === '1c') ? '1С' : $entry['peer'];
        }
        $parties = $this->labelParties($entry['direction'], $entry['peer_name']);
        $entry['sender_label'] = $parties['sender'];
        $entry['receiver_label'] = $parties['receiver'];
        $entry['message'] = $this->humanizeMessage($entry);
        return $entry;
    }

    /**
     * @param string $direction
     * @return string
     */
    public function labelDirection($direction)
    {
        if ($direction === 'in') {
            return 'Нам прислали';
        }
        if ($direction === 'reply') {
            return '1С ответила';
        }
        return 'Мы обратились';
    }

    /**
     * Отправитель и получатель для таблицы логов.
     * Исходящий запрос: парсер → внешняя система.
     * Входящие данные и ответ: внешняя система → парсер.
     *
     * @param string $direction
     * @param string $peerName
     * @return array sender, receiver
     */
    public function labelParties($direction, $peerName)
    {
        $peerName = (string)$peerName;
        $ourName = 'Парсер';
        if ($direction === 'in' || $direction === 'reply') {
            return array(
                'sender'   => $peerName,
                'receiver' => $ourName
            );
        }
        return array(
            'sender'   => $ourName,
            'receiver' => $peerName
        );
    }

    /**
     * @param string $transport
     * @return string
     */
    public function labelTransport($transport)
    {
        $map = array(
            'http'    => 'API',
            'sftp'    => 'Обмен файлами',
            'webhook' => 'Входящее уведомление'
        );
        return isset($map[$transport]) ? $map[$transport] : $transport;
    }

    /**
     * @param string $operation
     * @return string
     */
    public function labelOperation($operation)
    {
        $map = array(
            'HEAD'     => 'Проверка связи',
            'CONNECT'  => 'Проверка связи',
            'POST'     => 'Отправка заказа',
            'GET'      => 'Запрос данных',
            'LIST'     => 'Список файлов',
            'DOWNLOAD' => 'Скачивание файла',
            'MOVE'     => 'Перенос файла',
            'RECEIVE'  => 'Приём данных',
            'SKIP'     => 'Пропуск отправки'
        );
        return isset($map[$operation]) ? $map[$operation] : $operation;
    }

    /**
     * @param string $status
     * @return string
     */
    public function labelStatus($status)
    {
        $map = array(
            'OK'    => 'Успешно',
            'ERROR' => 'Ошибка',
            'SEND'  => 'Отправляется',
            'SKIP'  => 'Не отправляли'
        );
        $status = strtoupper((string)$status);
        return isset($map[$status]) ? $map[$status] : $status;
    }

    /**
     * Переводит старые технические тексты в понятные фразы.
     *
     * @param array $entry
     * @return string
     */
    private function humanizeMessage($entry)
    {
        $msg = isset($entry['message']) ? (string)$entry['message'] : '';
        if ($msg === '') {
            return $msg;
        }

        $invoice = isset($entry['invoice']) ? (string)$entry['invoice'] : '';
        if ($invoice === '' && preg_match('/#([0-9A-Za-z_-]+)/', $msg, $m)) {
            $invoice = $m[1];
        }
        $num = ($invoice !== '' && $invoice !== '?') ? $invoice : '';

        if (strpos($msg, 'Отправка заказа') === 0 || strpos($msg, 'Отправляем заказ') === 0) {
            return $num !== '' ? ('Отправляем заказ №' . $num . ' в 1С') : 'Отправляем заказ в 1С';
        }
        if (strpos($msg, 'Успешно отправлено') === 0) {
            return $num !== '' ? ('1С приняла заказ №' . $num) : '1С приняла заказ';
        }
        if (strpos($msg, 'Отправка в API отключена') === 0) {
            return 'Заказ в 1С не отправляли: обмен с 1С выключен в настройках';
        }
        if (strpos($msg, 'отправка отключена') !== false || strpos($msg, 'не отправляли') !== false) {
            if (preg_match('/типа «([^»]+)»/u', $msg, $tm)) {
                return 'Заказ в 1С не отправляли: для этого поставщика отключены «' . $tm[1] . '»';
            }
            return 'Заказ в 1С не отправляли: этот тип отключён в настройках';
        }
        if (strpos($msg, 'URL API не задан') === 0) {
            return 'Заказ в 1С не отправили: не указан адрес сервера 1С';
        }
        if (strpos($msg, 'Логин или пароль API') === 0) {
            return 'Заказ в 1С не отправили: не указаны логин или пароль';
        }

        $looksTechnical = (
            strpos($msg, 'HTTP') !== false
            || strpos($msg, 'Код:') === 0
            || strpos($msg, 'cURL') !== false
            || strpos($msg, 'Таймаут') !== false
            || strpos($msg, 'Не удалось подключиться') === 0
        );
        if ($looksTechnical && $entry['peer'] === '1c' && $entry['operation'] === 'POST') {
            $reason = $msg;
            if (!empty($entry['response'])) {
                $reason = $entry['response'];
            }
            $prefix = ($num !== '')
                ? ('1С не приняла заказ №' . $num . '. Причина: ')
                : '1С не приняла заказ. Причина: ';
            if ((int)$entry['http_code'] === 0) {
                return 'Не удалось связаться с 1С: нет ответа или истекло время ожидания';
            }
            return $prefix . $this->truncate($reason, 400);
        }

        return $msg;
    }

    /**
     * @param string $file
     * @param int    $limit
     * @return array
     */
    private function readJsonLines($file, $limit)
    {
        if ($file === null || !file_exists($file)) {
            return array();
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || empty($lines)) {
            return array();
        }
        $lines = array_slice($lines, -$limit);
        $lines = array_reverse($lines);
        $entries = array();
        foreach ($lines as $line) {
            $entry = json_decode($line, true);
            if (is_array($entry)) {
                $entries[] = $entry;
            }
        }
        return $entries;
    }

    /**
     * Старые записи api_send.log → новая схема.
     *
     * @param int $limit
     * @return array
     */
    private function readLegacyEntries($limit)
    {
        $raw = $this->readJsonLines($this->legacyFile, $limit);
        $out = array();
        foreach ($raw as $old) {
            $status = isset($old['status']) ? strtoupper((string)$old['status']) : '';
            $invoice = '';
            $msg = isset($old['message']) ? (string)$old['message'] : '';
            if (preg_match('/#([0-9A-Za-z_-]+)/', $msg, $m)) {
                $invoice = $m[1];
            }
            $operation = ($status === 'SKIP') ? 'SKIP' : 'POST';
            $direction = ($status === 'OK' || $status === 'ERROR') ? 'reply' : 'out';
            $out[] = array(
                'timestamp'  => isset($old['timestamp']) ? $old['timestamp'] : '',
                'direction'  => $direction,
                'peer'       => '1c',
                'peer_name'  => '1С',
                'transport'  => 'http',
                'operation'  => $operation,
                'status'     => $status,
                'http_code'  => isset($old['http_code']) ? $old['http_code'] : null,
                'file'       => isset($old['json_file']) ? $old['json_file'] : '',
                'json_file'  => isset($old['json_file']) ? $old['json_file'] : '',
                'source_xml' => isset($old['source_xml']) ? $old['source_xml'] : '',
                'invoice'    => $invoice,
                'message'    => $msg,
                'response'   => isset($old['response']) ? $old['response'] : '',
                'url'        => '',
                'legacy'     => 1
            );
        }
        return $out;
    }

    /**
     * @param string|null $str
     * @param int         $maxLen
     * @return string
     */
    private function truncate($str, $maxLen)
    {
        if ($str === null) {
            return '';
        }
        $str = (string)$str;
        if (function_exists('mb_strlen')) {
            if (mb_strlen($str) <= $maxLen) {
                return $str;
            }
            return mb_substr($str, 0, $maxLen) . '...';
        }
        if (strlen($str) <= $maxLen) {
            return $str;
        }
        return substr($str, 0, $maxLen) . '...';
    }
}
