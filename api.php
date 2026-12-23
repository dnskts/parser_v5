<?php
/**
 * ============================================================
 * API-ЭНДПОИНТ ДЛЯ ВЕБ-ИНТЕРФЕЙСА
 * ============================================================
 * 
 * Этот файл обрабатывает AJAX-запросы от веб-страницы.
 * Все запросы приходят с параметром "action", который определяет,
 * что именно нужно сделать.
 * 
 * Доступные действия:
 * 
 * - action=logs         — чанк app.log (GET: offset, limit, channel=files|runs|service)
 * - action=run          — запустить обработку файлов вручную (POST)
 * - action=settings     — получить настройки (GET) или сохранить (POST)
 * - action=clear_logs   — очистить файл логов (POST)
 * - action=clear_json   — удалить все JSON-файлы из json/ и json_api/ (POST)
 * - action=resend       — повторная отправка JSON в API 1С (POST: file, source=json|api)
 * - action=api_json     — payload в формате 1С из json_api/ (GET: file)
 * - action=save_api_json — сохранить отредактированный payload (POST: file, content)
 * - action=data_rows    — порция строк таблицы по поставщику (GET: supplier, offset, limit, sort, dir)
 * - action=test_order   — случайный тестовый заказ (POST: type, supplier) и отправка в 1С
 * - action=import_references — импорт справочников: multipart .txt и/или папка references/import/ (POST, сессия Setup)
 * - action=setup_get    — поставщики и галки отправки в 1С (GET, только из setup.php)
 * - action=setup_save   — сохранение галок отправки в 1С (POST, только из setup.php)
 * - action=setup_logs   — журнал настроек: строки app.log по импорту справочников,
 *                         сохранению галок и пропускам отправки (GET, только из setup.php)
 * - action=setup_diagnostics — сеть (1С, SFTP, SmartTravel) и права записи (GET, только из setup.php)
 * - action=setup_export_data — ZIP с данными сервера для ПК (GET mode=data|full, только из setup.php)
 * 
 * Все ответы возвращаются в формате JSON.
 * 
 * ============================================================
 */

// Определяем корневую папку проекта
define('BASE_DIR', __DIR__);

// Подключаем модуль обработки (он содержит функцию runProcessing)
require_once BASE_DIR . '/process.php';
require_once BASE_DIR . '/core/Logger.php';
require_once BASE_DIR . '/core/SettingsStore.php';

// Устанавливаем заголовки для JSON-ответа
header('Content-Type: application/json; charset=utf-8');

// Разрешаем запросы с той же страницы (защита от CORS-ошибок)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

// Получаем действие из параметра запроса
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Определяем метод HTTP-запроса (GET или POST)
$method = $_SERVER['REQUEST_METHOD'];

// Путь к файлу настроек
$configFile = BASE_DIR . '/config/settings.json';

// Создаём логгер для чтения логов
$logger = new Logger(BASE_DIR . '/logs/app.log');

// -------------------------------------------------------
// Обрабатываем запрос в зависимости от действия
// -------------------------------------------------------

switch ($action) {

    /**
     * ПОЛУЧЕНИЕ ЛОГОВ
     *
     * Чанк с конца app.log. GET: offset (пропуск с конца, 0=новые), limit (1..500).
     */
    case 'logs':
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
        $channel = isset($_GET['channel']) ? trim((string)$_GET['channel']) : '';
        if ($channel !== '') {
            $allowedChannels = array('files' => true, 'runs' => true, 'service' => true);
            if (!isset($allowedChannels[$channel])) {
                http_response_code(400);
                echo json_encode(array(
                    'status' => 'error',
                    'message' => 'Неизвестный channel (files|runs|service)'
                ), JSON_UNESCAPED_UNICODE);
                break;
            }
            $chunk = $logger->getChannelLinesChunk($channel, $offset, $limit);
            echo json_encode(array(
                'status'   => 'ok',
                'channel'  => $channel,
                'logs'     => $chunk['lines'],
                'offset'   => $chunk['offset'],
                'limit'    => $chunk['limit'],
                'has_more' => $chunk['has_more'],
                'scanned'  => isset($chunk['scanned']) ? $chunk['scanned'] : 0
            ), JSON_UNESCAPED_UNICODE);
            break;
        }
        // Без channel — прежнее поведение (сырой чанк), на случай внешних вызовов
        $chunk = $logger->getLinesChunk($offset, $limit);
        echo json_encode(array(
            'status'   => 'ok',
            'logs'     => $chunk['lines'],
            'offset'   => $chunk['offset'],
            'limit'    => $chunk['limit'],
            'has_more' => $chunk['has_more']
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ЗАПУСК ОБРАБОТКИ ВРУЧНУЮ
     * 
     * Запускает обработку файлов немедленно (без проверки интервала).
     * Принимает только POST-запросы для безопасности.
     */
    case 'run':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        // Запускаем обработку принудительно (force = true)
        $result = runProcessing(true);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        break;

    /**
     * НАСТРОЙКИ
     * 
     * GET  — возвращает текущие настройки (интервал обработки и т.д.)
     * POST — сохраняет новые настройки
     */
    case 'settings':
        if ($method === 'GET') {
            $settings = array_merge(
                array('interval' => 60, 'last_run' => 0),
                SettingsStore::load($configFile)
            );
            echo json_encode(array(
                'status'   => 'ok',
                'settings' => $settings
            ), JSON_UNESCAPED_UNICODE);

        } elseif ($method === 'POST') {
            // Получаем данные из тела запроса (JSON)
            $input = json_decode(file_get_contents('php://input'), true);

            if (!is_array($input)) {
                http_response_code(400);
                echo json_encode(array(
                    'status' => 'error',
                    'message' => 'Неверный формат данных'
                ), JSON_UNESCAPED_UNICODE);
                break;
            }

            $settings = array_merge(
                array('interval' => 60, 'last_run' => 0),
                SettingsStore::load($configFile)
            );

            $localPatch = array();

            // Обновляем интервал, если он передан
            if (isset($input['interval'])) {
                $interval = (int)$input['interval'];
                // Минимальный интервал — 10 секунд, максимальный — 86400 (сутки)
                $settings['interval'] = max(10, min(86400, $interval));
                $localPatch['interval'] = $settings['interval'];
            }

            // Порядок колонок таблицы data.php (только визуал, JSON не меняется)
            if (isset($input['data_column_order']) && is_array($input['data_column_order'])) {
                $settings['data_column_order'] = array_values($input['data_column_order']);
                $localPatch['data_column_order'] = $settings['data_column_order'];
            }

            if (!empty($localPatch) && !SettingsStore::saveLocalPatch($configFile, $localPatch)) {
                http_response_code(500);
                echo json_encode(array(
                    'status' => 'error',
                    'message' => 'Не удалось записать config/settings.local.json'
                ), JSON_UNESCAPED_UNICODE);
                break;
            }

            $logger->info("Настройки обновлены: интервал = {$settings['interval']} сек.");

            echo json_encode(array(
                'status'   => 'ok',
                'settings' => $settings,
                'message'  => 'Настройки сохранены'
            ), JSON_UNESCAPED_UNICODE);
        }
        break;

    /**
     * ОЧИСТКА ЛОГОВ
     * 
     * Удаляет все записи из файла логов.
     * Принимает только POST-запросы.
     */
    case 'clear_logs':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $logger->clear();
        echo json_encode(array(
            'status' => 'ok',
            'message' => 'Логи очищены'
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * УДАЛЕНИЕ ВСЕХ JSON-ФАЙЛОВ
     *
     * Удаляет все *.json файлы из папки json/.
     * Принимает только POST-запросы.
     */
    case 'clear_json':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        // json/ — заказы для таблицы, json_api/ — их копии в формате 1С.
        // Считаем только заказы, чтобы число совпадало со строками таблицы
        $deleted = 0;
        foreach (array(BASE_DIR . '/json', BASE_DIR . '/json_api') as $jsonDir) {
            if (!is_dir($jsonDir)) {
                continue;
            }
            $isOrdersDir = (basename($jsonDir) === 'json');
            foreach (glob($jsonDir . '/*.json') as $file) {
                if (is_file($file) && unlink($file) && $isOrdersDir) {
                    $deleted++;
                }
            }
        }

        echo json_encode(array(
            'status' => 'ok',
            'message' => "Удалено файлов: {$deleted}",
            'deleted' => $deleted
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ПОВТОРНАЯ ОТПРАВКА JSON В API 1С
     *
     * source = json (по умолчанию) — берётся заказ из json/, payload собирается
     * заново и обновляется копия в json_api/. Кнопка 🔄 на странице data.php.
     * source = api — отправляется json_api/ как есть (то, что видно и правится
     * в окне «JSON для 1С»); prepareForApi() на готовом payload идемпотентен.
     */
    case 'resend':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $jsonFile = isset($input['file']) ? $input['file'] : '';
        $fromApiDir = (isset($input['source']) && $input['source'] === 'api');

        if (empty($jsonFile) || !preg_match('/^[\w\-\.]+\.json$/', $jsonFile)) {
            http_response_code(400);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Некорректное имя файла'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $jsonPath = BASE_DIR . ($fromApiDir ? '/json_api/' : '/json/') . $jsonFile;
        if (!file_exists($jsonPath)) {
            http_response_code(404);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Файл не найден: ' . $jsonFile
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $orderData = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($orderData)) {
            http_response_code(400);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Невалидный JSON'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        require_once BASE_DIR . '/core/ApiSender.php';
        require_once BASE_DIR . '/core/SendPolicy.php';
        $resendSettings = SettingsStore::load($configFile);
        $apiConfig = isset($resendSettings['api']) ? $resendSettings['api'] : array();
        $apiSender = new ApiSender($apiConfig, BASE_DIR . '/logs/api_send.log', BASE_DIR . '/json_api');

        // Отправка из json/ — копия в json_api/ должна показывать последнее
        // отправленное; отредактированный payload перезаписывать не нужно
        if (!$fromApiDir) {
            $apiSender->writeApiPayload($orderData, $jsonFile);
        }

        $sourceXml = isset($orderData['SOURCE_FILE']) ? $orderData['SOURCE_FILE'] : '';

        // Ручная переотправка тоже подчиняется галкам поставщика (страница Setup).
        // Папка поставщика в заказе не хранится — определяем её по имени файла
        $resendPolicy = new SendPolicy(
            isset($resendSettings['setup']) ? $resendSettings['setup'] : array()
        );
        $resendFolder = $resendPolicy->detectFolder($jsonFile);
        $resendCheck = $resendPolicy->checkOrder($resendFolder, $orderData);

        if (!$resendCheck['allowed']) {
            $skipMessage = "Отправка отключена для типа «{$resendCheck['blocked_status']}»"
                . " (поставщик {$resendFolder}). Включите её на странице Setup.";
            $apiSender->logSkipped($jsonFile, $sourceXml, $skipMessage);
            echo json_encode(array(
                'status' => 'error',
                'message' => $skipMessage,
                'http_code' => null
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $apiSender->isAvailable();
        $sendResult = $apiSender->send($orderData, $jsonFile, $sourceXml);

        echo json_encode(array(
            'status' => $sendResult['success'] ? 'ok' : 'error',
            'message' => $sendResult['message'],
            'http_code' => $sendResult['http_code']
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * JSON В ФОРМАТЕ 1С (окно «JSON для 1С» на странице data.php)
     *
     * GET  ?file=… — отдаёт json_api/<file>. Для заказов, обработанных до
     *                появления папки, payload собирается из json/<file>.
     * POST {file, content} — сохраняет отредактированный payload.
     */
    case 'api_json':
        $jsonFile = isset($_GET['file']) ? $_GET['file'] : '';
        if (empty($jsonFile) || !preg_match('/^[\w\-\.]+\.json$/', $jsonFile)) {
            http_response_code(400);
            echo json_encode(array('status' => 'error', 'message' => 'Некорректное имя файла'), JSON_UNESCAPED_UNICODE);
            break;
        }

        $apiJsonPath = BASE_DIR . '/json_api/' . $jsonFile;
        if (file_exists($apiJsonPath)) {
            echo json_encode(array(
                'status'  => 'ok',
                'file'    => $jsonFile,
                'content' => file_get_contents($apiJsonPath)
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $orderPath = BASE_DIR . '/json/' . $jsonFile;
        if (!file_exists($orderPath)) {
            http_response_code(404);
            echo json_encode(array('status' => 'error', 'message' => 'Файл не найден: ' . $jsonFile), JSON_UNESCAPED_UNICODE);
            break;
        }

        $orderData = json_decode(file_get_contents($orderPath), true);
        if (!is_array($orderData)) {
            http_response_code(400);
            echo json_encode(array('status' => 'error', 'message' => 'Невалидный JSON заказа'), JSON_UNESCAPED_UNICODE);
            break;
        }

        require_once BASE_DIR . '/core/ApiSender.php';
        $apiJsonSettings = SettingsStore::load($configFile);
        $apiConfig = isset($apiJsonSettings['api']) ? $apiJsonSettings['api'] : array();
        $apiSender = new ApiSender($apiConfig, BASE_DIR . '/logs/api_send.log', BASE_DIR . '/json_api');
        $apiSender->writeApiPayload($orderData, $jsonFile);

        if (!file_exists($apiJsonPath)) {
            http_response_code(500);
            echo json_encode(array('status' => 'error', 'message' => 'Не удалось создать payload для ' . $jsonFile), JSON_UNESCAPED_UNICODE);
            break;
        }

        echo json_encode(array(
            'status'  => 'ok',
            'file'    => $jsonFile,
            'content' => file_get_contents($apiJsonPath)
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * СОХРАНЕНИЕ ОТРЕДАКТИРОВАННОГО JSON ДЛЯ 1С
     */
    case 'save_api_json':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array('status' => 'error', 'message' => 'Требуется POST-запрос'), JSON_UNESCAPED_UNICODE);
            break;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $jsonFile = isset($input['file']) ? $input['file'] : '';
        $content = isset($input['content']) ? (string)$input['content'] : '';

        if (empty($jsonFile) || !preg_match('/^[\w\-\.]+\.json$/', $jsonFile)) {
            http_response_code(400);
            echo json_encode(array('status' => 'error', 'message' => 'Некорректное имя файла'), JSON_UNESCAPED_UNICODE);
            break;
        }

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            http_response_code(400);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'JSON не разобран: ' . json_last_error_msg()
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $apiJsonDir = BASE_DIR . '/json_api';
        Utils::ensureDirectory($apiJsonDir);
        $apiJsonPath = $apiJsonDir . '/' . $jsonFile;

        // Перезаписываем нормализованным JSON: отступы и кириллица как у парсера
        $normalized = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($apiJsonPath, $normalized, LOCK_EX) === false) {
            http_response_code(500);
            echo json_encode(array('status' => 'error', 'message' => 'Не удалось записать ' . $jsonFile), JSON_UNESCAPED_UNICODE);
            break;
        }
        Utils::ensureOwnership($apiJsonPath);

        echo json_encode(array(
            'status'  => 'ok',
            'message' => 'Сохранено',
            'content' => $normalized
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * Случайный тестовый заказ: json/test_{supplier}_….json и отправка в 1С.
     * POST: type=air|rail|emd|hotel, supplier=папка парсера.
     */
    case 'test_order':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array('status' => 'error', 'message' => 'Требуется POST-запрос'), JSON_UNESCAPED_UNICODE);
            break;
        }
        $testInput = json_decode(file_get_contents('php://input'), true);
        $testType = (is_array($testInput) && isset($testInput['type'])) ? (string)$testInput['type'] : '';
        $testSupplier = (is_array($testInput) && isset($testInput['supplier'])) ? (string)$testInput['supplier'] : '';
        $testOptions = array(
            'segments' => (is_array($testInput) && isset($testInput['segments'])) ? $testInput['segments'] : null,
            'amount' => (is_array($testInput) && isset($testInput['amount'])) ? $testInput['amount'] : null,
            'supplier_fee_on' => is_array($testInput) && !empty($testInput['supplier_fee_on']),
            'supplier_fee' => (is_array($testInput) && isset($testInput['supplier_fee'])) ? $testInput['supplier_fee'] : null,
            'commission_on' => is_array($testInput) && !empty($testInput['commission_on']),
            'commission' => (is_array($testInput) && isset($testInput['commission'])) ? $testInput['commission'] : null,
            'status' => (is_array($testInput) && isset($testInput['status'])) ? $testInput['status'] : 'продажа',
            'penalty' => (is_array($testInput) && isset($testInput['penalty'])) ? $testInput['penalty'] : 0
        );
        require_once BASE_DIR . '/core/TestOrder.php';
        require_once BASE_DIR . '/core/ApiSender.php';
        require_once BASE_DIR . '/core/SendPolicy.php';
        $testSettings = SettingsStore::load($configFile);
        $uidProfile = isset($testSettings['references']['uid_profile'])
            ? $testSettings['references']['uid_profile']
            : 'prod';
        try {
            $factory = new TestOrder(BASE_DIR . '/references', $uidProfile);
            $built = $factory->build($testType, $testSupplier, $testOptions);
        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(array('status' => 'error', 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
            break;
        }
        $testOrder = $built['order'];
        $testFile = $built['file'];
        $jsonDir = BASE_DIR . '/json';
        Utils::ensureDirectory($jsonDir);
        $encodedOrder = json_encode($testOrder, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonPath = $jsonDir . '/' . $testFile;
        if ($encodedOrder === false || file_put_contents($jsonPath, $encodedOrder, LOCK_EX) === false) {
            http_response_code(500);
            echo json_encode(array('status' => 'error', 'message' => 'Не удалось записать JSON'), JSON_UNESCAPED_UNICODE);
            break;
        }
        Utils::ensureOwnership($jsonPath);

        $apiConfig = isset($testSettings['api']) ? $testSettings['api'] : array();
        $apiSender = new ApiSender($apiConfig, BASE_DIR . '/logs/api_send.log', BASE_DIR . '/json_api');
        $apiSender->writeApiPayload($testOrder, $testFile);
        $policy = new SendPolicy(isset($testSettings['setup']) ? $testSettings['setup'] : array());
        $check = $policy->checkOrder($testSupplier, $testOrder);
        $sendMessage = '';
        $sent = false;
        if (!$check['allowed']) {
            $sendMessage = "Отправка отключена для типа «{$check['blocked_status']}» (поставщик {$testSupplier})";
            $apiSender->logSkipped($testFile, 'test', $sendMessage);
        } else {
            $apiSender->isAvailable();
            $sendResult = $apiSender->send($testOrder, $testFile, 'test');
            $sent = !empty($sendResult['success']);
            $sendMessage = isset($sendResult['message']) ? $sendResult['message'] : '';
        }

        // В «Обработка файлов» на index.php — как у обычных файлов
        require_once BASE_DIR . '/core/ParserManager.php';
        require_once BASE_DIR . '/core/Processor.php';
        $testPm = new ParserManager(BASE_DIR . '/parsers', $logger);
        $testParser = $testPm->getParser($testSupplier);
        $supplierTitle = $testParser ? $testParser->getSupplierName() : $testSupplier;
        $logger->info("Поставщик \"{$supplierTitle}\": найдено 1 файл(ов) (тест)");
        $logger->info('Обработка файла: test');
        $hint = Processor::formatOrderSuccessHint($testOrder);
        $hintBlock = ($hint !== '') ? $hint . ' -> ' : '';
        $logger->success("Файл test успешно обработан -> {$hintBlock}JSON: {$testFile}");
        if (!$check['allowed']) {
            $logger->info("API 1С: {$sendMessage}");
        } elseif ($sent) {
            $logger->info("API 1С: {$sendMessage}");
        } else {
            $logger->warning("API 1С: {$sendMessage}");
        }

        echo json_encode(array(
            'status' => 'ok',
            'sent' => $sent,
            'message' => $sent ? 'Тестовый заказ отправлен в 1С' : ('Заказ записан в таблицу. ' . $sendMessage),
            'supplier' => $testSupplier,
            'file' => $testFile,
            'number' => $testOrder['PRODUCTS'][0]['NUMBER']
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ПОРЦИЯ СТРОК ТАБЛИЦЫ ДАННЫХ (для вкладок и «Загрузить ещё»)
     * GET: supplier (обязательно), offset (0), limit (50), sort (parsed_at|issue_date), dir (asc|desc)
     */
    case 'data_rows':
        $supplier = isset($_GET['supplier']) ? trim($_GET['supplier']) : '';
        if ($supplier === '' || !preg_match('/^[a-z0-9_]+$/i', $supplier)) {
            http_response_code(400);
            echo json_encode(array('status' => 'error', 'message' => 'Некорректный параметр supplier'), JSON_UNESCAPED_UNICODE);
            break;
        }
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $limit = max(1, min(100, $limit));
        $sortBy = isset($_GET['sort']) ? $_GET['sort'] : 'parsed_at';
        $sortDir = isset($_GET['dir']) && $_GET['dir'] === 'asc' ? 'asc' : 'desc';
        if (!in_array($sortBy, array('parsed_at', 'issue_date'))) {
            $sortBy = 'parsed_at';
        }

        $jsonDir = BASE_DIR . '/json';
        $allFiles = array();
        if (is_dir($jsonDir)) {
            $ownFiles = glob($jsonDir . '/' . $supplier . '_*.json');
            $testFiles = glob($jsonDir . '/test_' . $supplier . '_*.json');
            $allFiles = array_merge(
                is_array($ownFiles) ? $ownFiles : array(),
                is_array($testFiles) ? $testFiles : array()
            );
            usort($allFiles, function ($a, $b) use ($sortDir) {
                $cmp = filemtime($b) - filemtime($a);
                return ($sortDir === 'asc') ? -$cmp : $cmp;
            });
        }
        $totalFiles = count($allFiles);
        $filesSlice = array_slice($allFiles, $offset, $limit);
        $rows = array();
        require_once BASE_DIR . '/core/DataTableHelpers.php';
        require_once BASE_DIR . '/core/ApiSender.php';
        // Карта последнего OK/ERROR/SKIP по имени JSON — для значка в таблице
        $apiSenderForStatus = new ApiSender(
            array(),
            BASE_DIR . '/logs/api_send.log',
            null
        );
        $apiStatusMap = $apiSenderForStatus->getLatestStatusByJsonFile();
        foreach ($filesSlice as $filePath) {
            $fileRows = buildRowsFromJsonFile($filePath);
            foreach ($fileRows as $frIdx => $fileRow) {
                $jf = isset($fileRow['file']) ? $fileRow['file'] : '';
                if ($jf !== '' && isset($apiStatusMap[$jf])) {
                    $fileRows[$frIdx]['api_status'] = $apiStatusMap[$jf]['status'];
                    $fileRows[$frIdx]['api_message'] = $apiStatusMap[$jf]['message'];
                    $fileRows[$frIdx]['api_http_code'] = $apiStatusMap[$jf]['http_code'];
                } else {
                    $fileRows[$frIdx]['api_status'] = '';
                    $fileRows[$frIdx]['api_message'] = '';
                    $fileRows[$frIdx]['api_http_code'] = null;
                }
            }
            $rows = array_merge($rows, $fileRows);
        }
        if ($sortBy === 'issue_date') {
            usort($rows, function ($a, $b) use ($sortDir) {
                $va = isset($a['issue_date_raw']) ? $a['issue_date_raw'] : '00000000000000';
                $vb = isset($b['issue_date_raw']) ? $b['issue_date_raw'] : '00000000000000';
                $cmp = strcmp($va, $vb);
                return ($sortDir === 'asc') ? $cmp : -$cmp;
            });
        } else {
            usort($rows, function ($a, $b) use ($sortDir) {
                $va = isset($a['parsed_at']) ? $a['parsed_at'] : '0000-00-00 00:00:00';
                $vb = isset($b['parsed_at']) ? $b['parsed_at'] : '0000-00-00 00:00:00';
                $cmp = strcmp($va, $vb);
                return ($sortDir === 'asc') ? $cmp : -$cmp;
            });
        }
        $hasMore = ($offset + $limit) < $totalFiles;
        echo json_encode(array(
            'status' => 'ok',
            'rows' => $rows,
            'total_files' => $totalFiles,
            'has_more' => $hasMore,
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * СИНХРОНИЗАЦИЯ СПРАВОЧНИКОВ ВРУЧНУЮ
     *
     * Запускает syncAll() для всех включённых справочников.
     * Принимает только POST-запросы.
     */
    case 'sync_references':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        require_once BASE_DIR . '/core/ReferenceManager.php';
        $refSettingsAll = SettingsStore::load($configFile);
        $refConfig = isset($refSettingsAll['references']) ? $refSettingsAll['references'] : array();
        $refManager = new ReferenceManager(BASE_DIR . '/references', $logger, $refConfig);
        $syncResult = $refManager->syncAll();

        echo json_encode(array(
            'status' => 'ok',
            'message' => 'Синхронизация справочников завершена',
            'results' => $syncResult
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ИМПОРТ СПРАВОЧНИКОВ ИЗ ВЫГРУЗКИ 1С
     *
     * Читает файлы выгрузки из references/import/ и нормализует их
     * в references/*.json. Принимает только POST-запросы.
     * После успешного импорта удаляет *.txt из import/ и пишет
     * references.last_import в settings.local.json.
     */
    case 'import_references':
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Требуется POST-запрос'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['setup_auth'])) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нужно войти на странице Setup'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        // Сразу в лог — если этой строки нет, клик до PHP не дошёл
        $logger->info('API: запрос import_references');

        // Контрагенты.txt ~25 МБ: без лимита прокси/PHP часто рвут запрос молча
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        require_once BASE_DIR . '/core/ReferenceImporter.php';
        $importDir = BASE_DIR . '/references/import';
        Utils::ensureDirectory($importDir);

        // Гибрид: multipart .txt с диска пользователя и/или уже лежащие в import/
        $uploadedCount = 0;
        $uploadErrors = array();
        $uploadMax = ini_get('upload_max_filesize');
        $postMax = ini_get('post_max_size');
        if (!empty($_FILES['files'])) {
            $filesBag = $_FILES['files'];
            // Нормализуем к списку файлов (один или multiple)
            $names = isset($filesBag['name']) ? $filesBag['name'] : array();
            if (!is_array($names)) {
                $names = array($names);
                $filesBag = array(
                    'name' => array($filesBag['name']),
                    'type' => array(isset($filesBag['type']) ? $filesBag['type'] : ''),
                    'tmp_name' => array(isset($filesBag['tmp_name']) ? $filesBag['tmp_name'] : ''),
                    'error' => array(isset($filesBag['error']) ? $filesBag['error'] : UPLOAD_ERR_NO_FILE),
                    'size' => array(isset($filesBag['size']) ? $filesBag['size'] : 0)
                );
            }
            for ($fi = 0; $fi < count($names); $fi++) {
                $err = isset($filesBag['error'][$fi]) ? (int)$filesBag['error'][$fi] : UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    $uploadErrors[] = basename((string)$names[$fi])
                        . ' превышает лимит PHP (upload_max_filesize='
                        . $uploadMax . ', post_max_size=' . $postMax . ')';
                    continue;
                }
                if ($err !== UPLOAD_ERR_OK) {
                    $uploadErrors[] = basename((string)$names[$fi]) . ' — код ошибки upload ' . $err;
                    continue;
                }
                $base = basename((string)$names[$fi]);
                $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                if ($ext !== 'txt') {
                    $uploadErrors[] = $base . ' — допускается только .txt';
                    continue;
                }
                $dest = $importDir . DIRECTORY_SEPARATOR . $base;
                $tmp = isset($filesBag['tmp_name'][$fi]) ? $filesBag['tmp_name'][$fi] : '';
                if ($tmp === '' || !is_uploaded_file($tmp) || !@move_uploaded_file($tmp, $dest)) {
                    $uploadErrors[] = $base . ' — не удалось сохранить на сервер';
                    continue;
                }
                Utils::ensureOwnership($dest);
                $uploadedCount++;
            }
        }

        if (!empty($uploadErrors) && $uploadedCount === 0) {
            http_response_code(400);
            echo json_encode(array(
                'status' => 'error',
                'message' => implode('; ', $uploadErrors),
                'upload_max_filesize' => $uploadMax,
                'post_max_size' => $postMax
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $existingTxt = glob($importDir . DIRECTORY_SEPARATOR . '*.txt');
        if ($uploadedCount === 0 && (empty($existingTxt) || !is_array($existingTxt))) {
            http_response_code(400);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нет файлов: выберите .txt с диска или положите выгрузки в references/import/',
                'upload_max_filesize' => $uploadMax,
                'post_max_size' => $postMax
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $importer = new ReferenceImporter(
            $importDir,
            BASE_DIR . '/references',
            $logger
        );

        try {
            $importResult = $importer->importAll();
        } catch (Exception $e) {
            $logger->error('API: import_references — ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Ошибка импорта: ' . $e->getMessage()
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        // Короткая сводка для строки статуса в интерфейсе
        $importedTypes = 0;
        $importedRows = 0;
        $failedTypes = array();
        foreach ($importResult as $refType => $refInfo) {
            if ($refInfo['status'] === 'ok') {
                $importedTypes++;
                $importedRows += $refInfo['count'];
            } elseif ($refInfo['status'] === 'error') {
                $failedTypes[] = $refType;
            }
        }

        $cleaned = 0;
        $lastImport = null;
        if ($importedTypes > 0) {
            // Выгрузки больше не нужны — снимаем, чтобы не импортировать повторно по ошибке
            $cleaned = $importer->cleanupImportFiles();

            $lastImport = date('Y-m-d H:i:s');
            if (!SettingsStore::saveLocalPatch($configFile, array(
                'references' => array('last_import' => $lastImport)
            ))) {
                $logger->warning('API: import_references — не удалось записать references.last_import');
            }
        }

        $importMessage = "Справочников обновлено: {$importedTypes}, записей: {$importedRows}";
        if ($uploadedCount > 0) {
            $importMessage .= ", загружено с диска: {$uploadedCount}";
        }
        if ($cleaned > 0) {
            $importMessage .= ", удалено файлов выгрузки: {$cleaned}";
        }
        if (!empty($failedTypes)) {
            $importMessage .= '. Ошибки: ' . implode(', ', $failedTypes);
        }
        if (!empty($uploadErrors)) {
            $importMessage .= '. Upload: ' . implode('; ', $uploadErrors);
        }

        echo json_encode(array(
            'status'               => 'ok',
            'message'              => $importMessage,
            'imported'             => $importedTypes,
            'rows'                 => $importedRows,
            'uploaded'             => $uploadedCount,
            'cleaned'              => $cleaned,
            'last_import'          => $lastImport,
            'results'              => $importResult,
            'upload_max_filesize'  => $uploadMax,
            'post_max_size'        => $postMax
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * НАСТРОЙКИ ОТПРАВКИ В 1С ПО ПОСТАВЩИКАМ (страница setup.php)
     *
     * setup_get  (GET)  — список зарегистрированных парсеров и их галки
     * setup_save (POST) — сохранение галок в settings.local.json и ответ со свежим списком
     *
     * Доступно только при активной сессии setup.php (вход по паролю).
     */
    case 'setup_get':
    case 'setup_save':
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['setup_auth'])) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нужно войти на странице Setup'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        require_once BASE_DIR . '/core/ParserManager.php';
        require_once BASE_DIR . '/core/SendPolicy.php';

        $setupSettings = SettingsStore::load($configFile);

        // Список поставщиков берём у менеджера парсеров: новый парсер
        // появляется в настройках сам, руками ничего добавлять не нужно
        $setupParserManager = new ParserManager(BASE_DIR . '/parsers', $logger);
        $setupFolders = $setupParserManager->getRegisteredFolders();

        $setupMessage = '';
        if ($action === 'setup_save') {
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(array(
                    'status' => 'error',
                    'message' => 'Требуется POST-запрос'
                ), JSON_UNESCAPED_UNICODE);
                break;
            }

            $setupInput = json_decode(file_get_contents('php://input'), true);
            $rawSuppliers = (is_array($setupInput) && isset($setupInput['suppliers']))
                ? $setupInput['suppliers']
                : array();

            if (!isset($setupSettings['setup']) || !is_array($setupSettings['setup'])) {
                $setupSettings['setup'] = array();
            }
            $existingSuppliers = (isset($setupSettings['setup']['suppliers'])
                && is_array($setupSettings['setup']['suppliers']))
                ? $setupSettings['setup']['suppliers']
                : array();

            // Что именно поменялось — считаем до перезаписи настроек
            $normalizedSuppliers = SendPolicy::normalizeSuppliers($rawSuppliers, $setupFolders);
            $setupTypeLabels = SendPolicy::getTypeLabels();
            $setupChanges = array();

            foreach ($normalizedSuppliers as $changedFolder => $changedFlags) {
                $parserForLog = $setupParserManager->getParser($changedFolder);
                $supplierTitle = $parserForLog ? $parserForLog->getSupplierName() : $changedFolder;

                foreach ($changedFlags as $changedType => $isEnabled) {
                    // Нет записи в настройках = галка стояла (дефолт SendPolicy)
                    $wasEnabled = isset($existingSuppliers[$changedFolder][$changedType])
                        ? (bool)$existingSuppliers[$changedFolder][$changedType]
                        : true;
                    if ($wasEnabled === (bool)$isEnabled) {
                        continue;
                    }

                    if ($changedType === 'xml_enabled') {
                        $setupChanges[] = $isEnabled
                            ? "Setup: «{$supplierTitle}» — обработка XML-файлов из папки включена"
                            : "Setup: «{$supplierTitle}» — обработка XML-файлов из папки выключена";
                        continue;
                    }

                    if ($changedType === 'enabled') {
                        $setupChanges[] = $isEnabled
                            ? "Setup: «{$supplierTitle}» — обмен через API включён"
                            : "Setup: «{$supplierTitle}» — обмен через API выключен";
                        continue;
                    }

                    $typeTitle = isset($setupTypeLabels[$changedType])
                        ? $setupTypeLabels[$changedType]
                        : $changedType;
                    $setupChanges[] = $isEnabled
                        ? "Setup: «{$supplierTitle}» — «{$typeTitle}» - заказы этого типа отправляются в 1С"
                        : "Setup: «{$supplierTitle}» — «{$typeTitle}» - заказы этого типа в 1С не отправляются";
                }
            }

            // Папки отключённых парсеров не теряем — перекрываем только актуальные
            $setupSettings['setup']['suppliers'] = array_merge($existingSuppliers, $normalizedSuppliers);

            // Галки — в settings.local.json, чтобы git pull не сбрасывал их
            if (!SettingsStore::saveLocalPatch($configFile, array(
                'setup' => array('suppliers' => $setupSettings['setup']['suppliers'])
            ))) {
                $logger->error('API: setup_save — не удалось записать settings.local.json');
                http_response_code(500);
                echo json_encode(array(
                    'status' => 'error',
                    'message' => 'Не удалось записать config/settings.local.json'
                ), JSON_UNESCAPED_UNICODE);
                break;
            }

            if (empty($setupChanges)) {
                $logger->info('Setup: настройки отправки сохранены, изменений нет');
            } else {
                foreach ($setupChanges as $changeLine) {
                    $logger->info($changeLine);
                }
            }

            $setupMessage = empty($setupChanges)
                ? 'Настройки сохранены (без изменений)'
                : 'Настройки сохранены, изменений: ' . count($setupChanges);
        }

        $setupPolicy = new SendPolicy(
            isset($setupSettings['setup']) ? $setupSettings['setup'] : array()
        );

        $setupSuppliers = array();
        foreach ($setupFolders as $setupFolder) {
            $setupParser = $setupParserManager->getParser($setupFolder);
            $setupSuppliers[] = array(
                'folder' => $setupFolder,
                'name'   => $setupParser ? $setupParser->getSupplierName() : $setupFolder,
                'flags'  => $setupPolicy->getSupplierFlags($setupFolder)
            );
        }

        echo json_encode(array(
            'status'    => 'ok',
            'message'   => $setupMessage,
            'types'     => SendPolicy::getTypeLabels(),
            'suppliers' => $setupSuppliers
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ВЫГРУЗКА ДАННЫХ ДЛЯ ПК (страница setup.php)
     *
     * GET mode=data|full (по умолчанию data). Сессия setup, иначе 403.
     * Ответ — ZIP-файл (не JSON).
     * data: refs, settings, json, json_api, последние 100 файлов input
     * full: то же + весь input + logs
     */
    case 'setup_export_data':
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['setup_auth'])) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нужно войти на странице Setup'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $exportMode = isset($_GET['mode']) ? (string)$_GET['mode'] : 'data';
        if ($exportMode !== 'full') {
            $exportMode = 'data';
        }

        require_once BASE_DIR . '/core/SetupDataExport.php';
        try {
            $exporter = new SetupDataExport(BASE_DIR);
            $exportResult = $exporter->build($exportMode);
        } catch (Exception $e) {
            $logger->warning('Setup: выгрузка данных — ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(array(
                'status' => 'error',
                'message' => $e->getMessage()
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $sizeKb = round($exportResult['bytes'] / 1024, 1);
        $logger->info(
            'Setup: выгрузка данных для ПК (' . $exportResult['mode'] . ') — '
            . $exportResult['file_count'] . ' файлов, ' . $sizeKb . ' КБ'
        );

        // Сбрасываем JSON-заголовок, отданный в начале api.php
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $exportResult['filename'] . '"');
        header('Content-Length: ' . $exportResult['bytes']);
        header('Cache-Control: no-store');

        readfile($exportResult['path']);
        @unlink($exportResult['path']);
        exit;

    /**
     * ДИАГНОСТИКА СЕТИ И ПРАВ (страница setup.php)
     *
     * Лёгкие проверки: HEAD к 1С, короткое SFTP-подключение, GET к SmartTravel,
     * пробная запись в рабочие папки. Заказ в 1С не отправляется.
     * GET. Без сессии setup — HTTP 403.
     */
    case 'setup_diagnostics':
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['setup_auth'])) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нужно войти на странице Setup'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $diagSettings = SettingsStore::load($configFile);

        require_once BASE_DIR . '/core/SetupDiagnostics.php';
        $diag = new SetupDiagnostics(BASE_DIR);
        $diagResult = $diag->run($diagSettings);

        $logger->info(
            'Setup: диагностика — OK: ' . $diagResult['ok']
            . ', FAIL: ' . $diagResult['fail']
            . ', SKIP: ' . $diagResult['skip']
        );

        echo json_encode(array(
            'status' => 'ok',
            'checks' => $diagResult['checks'],
            'ok'     => $diagResult['ok'],
            'fail'   => $diagResult['fail'],
            'skip'   => $diagResult['skip']
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * ЖУРНАЛ НАСТРОЕК (страница setup.php)
     *
     * Чанк app.log только со строками по теме настроек: импорт справочников,
     * сохранение галок, пропуски отправки в 1С.
     * GET: offset (пропуск подходящих строк с конца, 0=новые), limit (1..200).
     *
     * Отдельное действие, а не часть блока setup_get/setup_save (там тяжелее
     * инициализация). Опрос журнала идёт раз в несколько секунд.
     */
    case 'setup_logs':
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['setup_auth'])) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 'error',
                'message' => 'Нужно войти на странице Setup'
            ), JSON_UNESCAPED_UNICODE);
            break;
        }

        $setupLogsOffset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $setupLogsLimit = isset($_GET['limit']) ? (int)$_GET['limit'] : 60;
        $setupLogsLimit = max(1, min(200, $setupLogsLimit));

        // Чем глубже уходим в историю, тем больше строк лога просматриваем
        $setupLogsMaxScan = min(50000, 4000 + $setupLogsOffset * 150);

        $setupLogsChunk = $logger->getFilteredLinesChunk(
            array('setup', 'отправка отключена', 'import_references', 'импорт', 'справочник'),
            $setupLogsOffset,
            $setupLogsLimit,
            $setupLogsMaxScan
        );

        echo json_encode(array(
            'status'   => 'ok',
            'logs'     => $setupLogsChunk['lines'],
            'offset'   => $setupLogsChunk['offset'],
            'limit'    => $setupLogsChunk['limit'],
            'has_more' => $setupLogsChunk['has_more']
        ), JSON_UNESCAPED_UNICODE);
        break;

    /**
     * НЕИЗВЕСТНОЕ ДЕЙСТВИЕ
     */
    default:
        http_response_code(400);
        echo json_encode(array(
            'status' => 'error',
            'message' => 'Неизвестное действие: ' . $action
        ), JSON_UNESCAPED_UNICODE);
        break;
}
