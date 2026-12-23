<?php
/**
 * ============================================================
 * ОСНОВНОЙ ОБРАБОТЧИК ФАЙЛОВ
 * ============================================================
 * 
 * Этот файл содержит главную логику работы системы:
 * 
 * 1. Обходит папки всех зарегистрированных поставщиков (input/имя_поставщика/)
 * 2. Находит XML-файлы, которые ещё не были обработаны
 * 3. Вызывает соответствующий парсер для каждого файла
 * 4. Сохраняет результат в формате JSON в папку json/
 * 5. Перемещает обработанный XML-файл:
 *    - В подпапку Processed/ — если обработка прошла успешно
 *    - В подпапку Error/ — если произошла ошибка
 * 
 * Также здесь реализована проверка интервала обработки:
 * система запускает обработку только если прошло достаточно
 * времени с момента предыдущего запуска.
 * ============================================================
 */

// Подключаем все необходимые компоненты системы
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/ParserManager.php';
require_once __DIR__ . '/ApiSender.php';
require_once __DIR__ . '/Utils.php';
require_once __DIR__ . '/SettingsStore.php';
require_once __DIR__ . '/ReferenceManager.php';
require_once __DIR__ . '/SendPolicy.php';

class Processor
{
    /** @var string Путь к папке с входными XML-файлами (input/) */
    private $inputDir;

    /** @var string Путь к папке для выходных JSON-файлов (json/) */
    private $outputDir;

    /** @var string Путь к файлу настроек (config/settings.json) */
    private $configFile;

    /** @var Logger Объект логгера */
    private $logger;

    /** @var ParserManager Менеджер парсеров */
    private $parserManager;

    /** @var ApiSender Отправщик заказов в API 1С */
    private $apiSender;

    /** @var ReferenceManager Менеджер справочников */
    private $referenceManager;

    /** @var SendPolicy Галки XML из папки, обмена через API и отправки в 1С */
    private $sendPolicy;

    /**
     * Создание обработчика.
     * 
     * @param string $inputDir   — путь к папке input/
     * @param string $outputDir  — путь к папке json/
     * @param string $configFile — путь к файлу настроек
     * @param Logger $logger     — объект логгера
     * @param ParserManager $parserManager — менеджер парсеров
     */
    public function __construct($inputDir, $outputDir, $configFile, $logger, $parserManager)
    {
        $this->inputDir = $inputDir;
        $this->outputDir = $outputDir;
        $this->configFile = $configFile;
        $this->logger = $logger;
        $this->parserManager = $parserManager;

        // Создаём папку для JSON, если её ещё нет
        Utils::ensureDirectory($this->outputDir);

        // Инициализируем отправщик в API 1С
        $settings = $this->loadSettings();
        $apiConfig = isset($settings['api']) ? $settings['api'] : array();
        $apiLogFile = dirname($this->configFile) . '/../logs/api_send.log';
        $apiJsonDir = dirname($this->outputDir) . DIRECTORY_SEPARATOR . 'json_api';
        $this->apiSender = new ApiSender($apiConfig, $apiLogFile, $apiJsonDir);

        // Инициализируем менеджер справочников
        $referencesDir = dirname($this->configFile) . '/../references';
        $refSettings = isset($settings['references']) ? $settings['references'] : array();
        $this->referenceManager = new ReferenceManager($referencesDir, $this->logger, $refSettings);

        // Галки поставщиков со страницы setup.php: XML из папки, API, отправка в 1С
        $setupConfig = isset($settings['setup']) ? $settings['setup'] : array();
        $this->sendPolicy = new SendPolicy($setupConfig);
    }

    /**
     * Запуск обработки всех файлов.
     * 
     * Это главный метод, который вызывается при каждом запуске обработки
     * (по таймеру, через cron или вручную).
     * 
     * @param bool $force — если true, обработка запускается принудительно,
     *                       без проверки интервала (для ручного запуска)
     * @return array — результат обработки: количество обработанных файлов и ошибок
     */
    public function run($force = false)
    {
        // Проверяем, прошёл ли нужный интервал с момента последней обработки
        if (!$force && !$this->isIntervalPassed()) {
            return array(
                'status' => 'skipped',
                'message' => 'Интервал обработки ещё не прошёл'
            );
        }

        // Баннер «Начата обработка» не пишем: на главной в «Истории запусков»
        // одна строка на цикл — «Обработка завершена: …»

        // Счётчики для итогового отчёта
        $totalProcessed = 0;
        $totalErrors = 0;
        $totalFiles = 0;

        // Получаем список всех зарегистрированных папок поставщиков
        $folders = $this->parserManager->getRegisteredFolders();

        if (empty($folders)) {
            $this->logger->warning('Нет зарегистрированных парсеров — нечего обрабатывать');
            $this->updateLastRunTime();
            return array(
                'status' => 'ok',
                'processed' => 0,
                'errors' => 0,
                'total' => 0
            );
        }

        // Сначала ищем файлы. В 1С ходим только если что-то нашлось.
        $jobs = array();
        foreach ($folders as $folder) {
            // Галка «Обработка XML-файлов из папки» — файлы остаются на месте
            if (!$this->sendPolicy->isXmlEnabled($folder)) {
                continue;
            }

            $supplierDir = $this->inputDir . DIRECTORY_SEPARATOR . $folder;

            if (!is_dir($supplierDir)) {
                $this->logger->warning("Папка поставщика не найдена: {$supplierDir}");
                continue;
            }

            $this->ensureSubfolders($supplierDir);

            $parser = $this->parserManager->getParser($folder);
            if ($parser === null) {
                $this->logger->error("Парсер для папки '{$folder}' не найден");
                continue;
            }

            $allInputFiles = $this->listInputFiles($supplierDir);

            // Пустая папка — молча пропускаем (в журнал не пишем)
            if (empty($allInputFiles)) {
                continue;
            }

            $this->logger->info(
                "Поставщик \"{$parser->getSupplierName()}\": найдено "
                . count($allInputFiles) . " файл(ов)"
            );

            $jobs[] = array(
                'folder' => $folder,
                'parser' => $parser,
                'supplierDir' => $supplierDir,
                'files' => $allInputFiles
            );
        }

        $apiAvailable = false;
        if (!empty($jobs)) {
            $apiAvailable = $this->apiSender->isAvailable();
            if (!$apiAvailable) {
                $this->logger->info('API 1С недоступен — отправка пропущена');
            }
        }

        foreach ($jobs as $job) {
            $folder = $job['folder'];
            $parser = $job['parser'];
            $supplierDir = $job['supplierDir'];
            $allInputFiles = $job['files'];

            // Обрабатываем каждый файл
            foreach ($allInputFiles as $xmlFile) {
                $totalFiles++;
                $fileName = basename($xmlFile);

                try {
                    $this->logger->info("Обработка файла: {$fileName}");

                    $t0 = microtime(true);
                    $orderData = $parser->parse($xmlFile);
                    $t1 = microtime(true);
                    $this->logger->info("Время парсинга {$fileName}: " . round($t1 - $t0, 2) . " с");

                    if ($orderData === null) {
                        $this->logger->info("Файл {$fileName} без выписки — в 1С не отправляется");
                        $this->moveFile(
                            $xmlFile,
                            $supplierDir . DIRECTORY_SEPARATOR . 'Processed' . DIRECTORY_SEPARATOR . $fileName
                        );
                        continue;
                    }

                    // Один ORDER (есть UID) или массив ORDER-ов (PULL-режим SmartTravel)
                    if (isset($orderData['UID'])) {
                        $ordersList = array($orderData);
                    } else {
                        $ordersList = array_values($orderData);
                    }

                    $savedJsonFiles = array();
                    $successHints = array();
                    foreach ($ordersList as $singleOrder) {
                        // Обогащение справочниками (подстановка UID)
                        $refResult = $this->referenceManager->enrich($singleOrder, $folder, $fileName);
                        $singleOrder = $refResult['order'];
                        foreach ($refResult['warnings'] as $refWarn) {
                            $this->logger->warning($refWarn);
                        }

                        $hint = self::formatOrderSuccessHint($singleOrder);
                        if ($hint !== '') {
                            $successHints[] = $hint;
                        }

                        $jsonFileName = $this->saveJson($singleOrder, $fileName, $folder);
                        $savedJsonFiles[] = $jsonFileName;

                        // Копия payload в json_api/ — пишем всегда, даже если
                        // API выключен: по ней видно, что уходит в 1С
                        $this->apiSender->writeApiPayload($singleOrder, $jsonFileName);

                        // Галки поставщика на странице Setup могут запрещать
                        // отправку отдельных типов услуг (например, возвратов)
                        $policy = $this->sendPolicy->checkOrder($folder, $singleOrder);

                        if (!$policy['allowed']) {
                            $skipMessage = "отправка отключена для типа «{$policy['blocked_status']}»"
                                . " (поставщик {$folder}, страница Setup)";
                            $this->logger->info("API 1С: {$skipMessage}");
                            $this->apiSender->logSkipped($jsonFileName, $fileName, $skipMessage);
                        } elseif ($apiAvailable) {
                            // Отправка в 1С происходит ВСЕГДА, даже без UID
                            try {
                                $apiResult = $this->apiSender->send($singleOrder, $jsonFileName, $fileName);
                                if ($apiResult['success']) {
                                    $this->logger->info("API 1С: {$apiResult['message']}");
                                } else {
                                    $this->logger->warning("API 1С: {$apiResult['message']}");
                                }
                            } catch (Exception $apiEx) {
                                $this->logger->warning(
                                    "API 1С: исключение при отправке {$jsonFileName}: " . $apiEx->getMessage()
                                );
                            }
                        }
                    }

                    // Предупреждения справочников не считаются ошибкой обработки:
                    // файл уходит в Processed/, ненайденные коды остаются в app.log
                    $this->moveFile(
                        $xmlFile,
                        $supplierDir . DIRECTORY_SEPARATOR . 'Processed' . DIRECTORY_SEPARATOR . $fileName
                    );

                    $jsonList = implode(', ', $savedJsonFiles);
                    $hintBlock = !empty($successHints)
                        ? implode(' ; ', $successHints) . ' -> '
                        : '';
                    $this->logger->success(
                        "Файл {$fileName} успешно обработан -> {$hintBlock}JSON: {$jsonList}"
                    );
                    $totalProcessed++;
                } catch (Exception $e) {
                    // Если произошла ошибка — перемещаем файл в папку Error
                    $this->logger->error(
                        "Ошибка при обработке файла {$fileName}: " . $e->getMessage()
                    );

                    $this->moveFile(
                        $xmlFile,
                        $supplierDir . DIRECTORY_SEPARATOR . 'Error' . DIRECTORY_SEPARATOR . $fileName
                    );

                    $totalErrors++;
                }
            }
        }

        // Обновляем время последнего запуска
        $this->updateLastRunTime();

        $this->logger->info(
            "========== Обработка завершена: обработано {$totalProcessed}, "
            . "ошибок {$totalErrors}, всего файлов {$totalFiles} =========="
        );

        return array(
            'status' => 'ok',
            'processed' => $totalProcessed,
            'errors' => $totalErrors,
            'total' => $totalFiles
        );
    }

    /**
     * Обработка одного файла (для webhook и PullSync).
     *
     * @param string $filePath — полный путь к файлу
     * @param string $folder   — имя папки поставщика (e.g. 'smarttravel')
     * @return array — processed (int), errors (int), json_files (array)
     */
    public function processSingleFile($filePath, $folder)
    {
        $result = array('processed' => 0, 'errors' => 0, 'json_files' => array());
        $fileName = basename($filePath);
        $supplierDir = $this->inputDir . DIRECTORY_SEPARATOR . $folder;

        // Обмен через API мог сохранить файл, но разбор папки выключен
        if (!$this->sendPolicy->isXmlEnabled($folder)) {
            $this->logger->info(
                "Обработка XML из папки выключена для {$folder} — файл {$fileName} оставлен"
            );
            return $result;
        }

        $this->ensureSubfolders($supplierDir);

        $parser = $this->parserManager->getParser($folder);
        if ($parser === null) {
            $this->logger->error("processSingleFile: парсер для '{$folder}' не найден");
            $result['errors'] = 1;
            return $result;
        }

        try {
            $this->logger->info("Обработка файла (single): {$fileName}");
            $orderData = $parser->parse($filePath);

            if ($orderData === null) {
                $this->logger->info("Файл {$fileName} без выписки — в 1С не отправляется");
                $this->moveFile(
                    $filePath,
                    $supplierDir . DIRECTORY_SEPARATOR . 'Processed' . DIRECTORY_SEPARATOR . $fileName
                );
                return $result;
            }

            // Файл разобран в заказ — проверяем 1С перед отправкой
            $apiAvailable = $this->apiSender->isAvailable();
            if (!$apiAvailable) {
                $this->logger->info('API 1С недоступен — отправка пропущена');
            }

            if (isset($orderData['UID'])) {
                $ordersList = array($orderData);
            } else {
                $ordersList = array_values($orderData);
            }

            $successHints = array();
            foreach ($ordersList as $singleOrder) {
                // Обогащение справочниками (подстановка UID)
                $refResult = $this->referenceManager->enrich($singleOrder, $folder, $fileName);
                $singleOrder = $refResult['order'];
                foreach ($refResult['warnings'] as $refWarn) {
                    $this->logger->warning($refWarn);
                }

                $hint = self::formatOrderSuccessHint($singleOrder);
                if ($hint !== '') {
                    $successHints[] = $hint;
                }

                $jsonFileName = $this->saveJson($singleOrder, $fileName, $folder);
                $result['json_files'][] = $jsonFileName;

                $this->apiSender->writeApiPayload($singleOrder, $jsonFileName);

                // Галки поставщика на странице Setup
                $policy = $this->sendPolicy->checkOrder($folder, $singleOrder);

                if (!$policy['allowed']) {
                    $skipMessage = "отправка отключена для типа «{$policy['blocked_status']}»"
                        . " (поставщик {$folder}, страница Setup)";
                    $this->logger->info("API 1С (single): {$skipMessage}");
                    $this->apiSender->logSkipped($jsonFileName, $fileName, $skipMessage);
                } elseif ($apiAvailable) {
                    try {
                        $this->apiSender->send($singleOrder, $jsonFileName, $fileName);
                    } catch (Exception $apiEx) {
                        $this->logger->warning("API 1С (single): " . $apiEx->getMessage());
                    }
                }
            }

            // Предупреждения справочников не считаются ошибкой обработки
            $this->moveFile(
                $filePath,
                $supplierDir . DIRECTORY_SEPARATOR . 'Processed' . DIRECTORY_SEPARATOR . $fileName
            );

            $result['processed'] = count($ordersList);
            $jsonList = implode(', ', $result['json_files']);
            $hintBlock = !empty($successHints)
                ? implode(' ; ', $successHints) . ' -> '
                : '';
            $this->logger->success(
                "Файл {$fileName} успешно обработан -> {$hintBlock}JSON: {$jsonList}"
            );

        } catch (Exception $e) {
            $this->logger->error("processSingleFile: ошибка {$fileName}: " . $e->getMessage());
            $this->moveFile(
                $filePath,
                $supplierDir . DIRECTORY_SEPARATOR . 'Error' . DIRECTORY_SEPARATOR . $fileName
            );
            $result['errors'] = 1;
        }

        return $result;
    }

    /**
     * Сохраняет данные заказа в JSON-файл.
     * 
     * JSON-файл сохраняется в папку json/ с именем, основанным на
     * имени исходного XML-файла и текущем времени.
     * 
     * @param array  $data     — данные заказа в формате ORDER
     * @param string $sourceFileName — имя исходного XML-файла
     * @param string $folder   — имя папки поставщика
     * @return string — имя созданного JSON-файла
     * @throws Exception — если не удалось сохранить файл
     */
    private function saveJson($data, $sourceFileName, $folder)
    {
        // Формируем имя JSON-файла: поставщик_исходноеимя_дата.json
        $baseName = pathinfo($sourceFileName, PATHINFO_FILENAME);
        $timestamp = date('Ymd_His');
        $jsonFileName = "{$folder}_{$baseName}_{$timestamp}.json";
        $jsonFilePath = $this->outputDir . DIRECTORY_SEPARATOR . $jsonFileName;

        // Преобразуем массив PHP в красиво отформатированный JSON
        // JSON_PRETTY_PRINT — делает JSON читаемым (с отступами)
        // JSON_UNESCAPED_UNICODE — сохраняет кириллицу без кодирования
        // JSON_UNESCAPED_SLASHES — не экранирует слеши
        $jsonContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($jsonContent === false) {
            throw new Exception("Не удалось преобразовать данные в JSON: " . json_last_error_msg());
        }

        // Записываем JSON в файл
        $result = file_put_contents($jsonFilePath, $jsonContent, LOCK_EX);

        if ($result === false) {
            throw new Exception("Не удалось сохранить JSON-файл: {$jsonFilePath}");
        }

        Utils::ensureOwnership($jsonFilePath);

        return $jsonFileName;
    }

    /**
     * Краткая сводка заказа для SUCCESS в журнале «Обработка файлов»:
     * «номер | авиакомпания | пассажир» (несколько продуктов — через « ; »).
     *
     * @param array $order — ORDER после enrich()
     * @return string
     */
    public static function formatOrderSuccessHint($order)
    {
        if (!is_array($order) || empty($order['PRODUCTS']) || !is_array($order['PRODUCTS'])) {
            return '';
        }

        $parts = array();
        foreach ($order['PRODUCTS'] as $product) {
            if (!is_array($product)) {
                continue;
            }
            $number = isset($product['NUMBER']) ? trim((string)$product['NUMBER']) : '';
            $carrier = self::formatCarrierForLog(
                isset($product['CARRIER']) ? $product['CARRIER'] : ''
            );
            $traveller = isset($product['TRAVELLER']) ? trim((string)$product['TRAVELLER']) : '';
            if ($number === '' && $carrier === '' && $traveller === '') {
                continue;
            }
            $parts[] = $number . ' | ' . $carrier . ' | ' . $traveller;
        }

        return implode(' ; ', $parts);
    }

    /**
     * Код/название перевозчика для лога (после enrich — объект {UID,CODE,NAME}).
     *
     * @param mixed $value
     * @return string
     */
    public static function formatCarrierForLog($value)
    {
        if (is_array($value)) {
            if (isset($value['CODE']) && trim((string)$value['CODE']) !== '') {
                return trim((string)$value['CODE']);
            }
            if (isset($value['NAME']) && trim((string)$value['NAME']) !== '') {
                return trim((string)$value['NAME']);
            }
            return '';
        }
        if (is_string($value) || is_numeric($value)) {
            $s = trim((string)$value);
            if ($s === ApiSender::RAIL_CARRIER_UID) {
                return 'РЖД';
            }
            return $s;
        }
        return '';
    }

    /**
     * Перемещает файл из одного места в другое.
     * 
     * Если файл с таким именем уже есть в целевой папке,
     * к имени добавляется временная метка, чтобы не потерять данные.
     * 
     * @param string $source      — откуда переместить
     * @param string $destination — куда переместить
     */
    private function moveFile($source, $destination)
    {
        // Если файл с таким именем уже существует — добавляем к имени дату
        if (file_exists($destination)) {
            $pathInfo = pathinfo($destination);
            $timestamp = date('Ymd_His');
            $destination = $pathInfo['dirname'] . DIRECTORY_SEPARATOR 
                         . $pathInfo['filename'] . "_{$timestamp}." . $pathInfo['extension'];
        }

        // Перемещаем файл
        if (!rename($source, $destination)) {
            $this->logger->error(
                "Не удалось переместить файл: {$source} -> {$destination}"
            );
        } else {
            Utils::ensureOwnership($destination);
        }
    }

    /**
     * Входные файлы поставщика: XML и JSON в корне папки (без Processed/Error).
     *
     * @param string $supplierDir — путь к папке поставщика
     * @return array
     */
    private function listInputFiles($supplierDir)
    {
        $xmlFiles = glob($supplierDir . DIRECTORY_SEPARATOR . '*.xml');
        $jsonInputFiles = glob($supplierDir . DIRECTORY_SEPARATOR . '*.json');
        return array_merge(
            is_array($xmlFiles) ? $xmlFiles : array(),
            is_array($jsonInputFiles) ? $jsonInputFiles : array()
        );
    }

    /**
     * Создаёт подпапки Processed и Error внутри папки поставщика,
     * если они ещё не существуют.
     * 
     * @param string $supplierDir — путь к папке поставщика
     */
    private function ensureSubfolders($supplierDir)
    {
        $processed = $supplierDir . DIRECTORY_SEPARATOR . 'Processed';
        $error = $supplierDir . DIRECTORY_SEPARATOR . 'Error';

        Utils::ensureDirectory($processed);
        Utils::ensureDirectory($error);
    }

    /**
     * Проверяет, прошёл ли заданный интервал с момента последней обработки.
     * 
     * Читает время последнего запуска и интервал из файла настроек.
     * Если прошло достаточно времени — возвращает true.
     * 
     * @return bool — true, если можно запускать обработку
     */
    private function isIntervalPassed()
    {
        $settings = $this->loadSettings();

        // Интервал в секундах (по умолчанию 60 секунд = 1 минута)
        $interval = isset($settings['interval']) ? (int)$settings['interval'] : 60;

        // Время последнего запуска (0 = никогда не запускалась)
        $lastRun = isset($settings['last_run']) ? (int)$settings['last_run'] : 0;

        // Текущее время минус время последнего запуска >= интервал
        return (time() - $lastRun) >= $interval;
    }

    /**
     * Обновляет время последнего запуска в файле настроек.
     */
    private function updateLastRunTime()
    {
        SettingsStore::saveLocalPatch($this->configFile, array(
            'last_run' => time()
        ));
    }

    /**
     * Читает настройки: settings.json + settings.local.json.
     *
     * @return array — массив настроек
     */
    private function loadSettings()
    {
        $settings = SettingsStore::load($this->configFile);
        if (empty($settings)) {
            return array('interval' => 60, 'last_run' => 0);
        }
        return $settings;
    }
}
