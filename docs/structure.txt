# Структура проекта XML Parser v5

Документ описывает все директории и файлы проекта. Используется для ориентации в коде и для контекста AI-ассистентов.

---

## Директории

| Путь | Назначение |
|------|------------|
| `config/` | Конфигурация: настройки приложения, интервал обработки, API 1С, SFTP, timestamp последней SFTP-синхронизации |
| `core/` | Ядро системы: логгер, менеджер парсеров, обработчик (Processor), отправка в API, SFTP-клиент, утилиты, интерфейс парсера |
| `parsers/` | Реализации парсеров (plug-and-play). Каждый парсер — один PHP-файл, реализующий ParserInterface |
| `parsers/constants/` | Справочники констант и маппингов для парсеров (например, типы пассажиров, пол, классы обслуживания) |
| `input/` | Входные файлы (XML, JSON). Подпапки поставщиков (moyagent, smarttravel, demo_hotel) с Processed/Error через `.gitkeep`. В корне репозитория: тестовый `test.xml`. Содержимое Processed/Error и рабочие XML не в git. |
| `json/` | Выходные JSON-файлы после обработки (ORDER после enrich(), источник таблицы data.php). Имя: `{папка_поставщика}_{имя_xml}_{Ymd_His}.json`. Папка в git через `.gitkeep` (содержимое в .gitignore); при первом запуске Processor создаёт её через ensureDirectory. |
| `json_api/` | Копии payload ровно в том виде, в каком они уходят в 1С (после ApiSender::prepareForApi()). Имена файлов совпадают с `json/`. Пишется всегда, даже при выключенном API; смотреть и править через окно «JSON для 1С» на data.php. Папка в git через `.gitkeep`. |
| `logs/` | Логи: app.log (основной), api_send.log (отправки в 1С, JSON Lines), api_ext.log (все внешние обращения: 1С и поставщики), sftp_sync.log (SFTP), pull_sync.log (SmartTravel PULL), webhook.log (SmartTravel PUSH). В git только `.gitkeep`. |
| `bugs/` | Локальные XML/образцы для разбора багов (с ПДн). **Не в git** (`.gitignore`). |
| `tests/` | Тесты. В tests/fixtures/ — XML/JSON-фикстуры для автотестов парсеров (MoyAgent + SmartTravel) |
| `assets/` | Фронтенд: общие стили (style.css), скрипт панели (app.js), библиотека для выгрузки XLSX |
| `references/` | Справочники для подстановки UID из 1С. JSON-файлы с массивами `{uid, code, name}`. **Не в git** (актуальные — на сервере / вручную на ПК); в репозитории только `.gitkeep` и `import/.gitkeep`. Заполняются импортом из `references/import/` (ReferenceImporter), вручную или через API 1С (syncAll). |
| `docs/` | Документация проекта и AI-контекст: текущее состояние, changelog AI, полная структура, системный промпт; для каждого основного `.md` — UTF-8 зеркало `.txt` (обновление через `scripts/sync-docs-to-txt.php`) |
| `.cursor/` | Локальные настройки Cursor IDE — в `.gitignore`, в репозиторий не попадает |

---

## Файлы конфигурации (config/)

| Файл | Описание |
|------|----------|
| `config/settings.json` | Базовый файл настроек **в git**: секции `api`, `sftp`, `smarttravel`, `references` (пароли/URL/uid_profile), `setup.password`, дефолтные `setup.suppliers`. Runtime-поля (галки, last_run, interval, порядок колонок/вкладок, last_import) перекрываются из local. |
| `config/settings.local.json` | Overlay **не в git**. Пишется через `SettingsStore::saveLocalPatch`. При чтении deep-merge поверх `settings.json` (local побеждает). Создаётся при первом `load`, если файла ещё нет (миграция из base). Среди runtime-полей — галки страницы логов API (`api_logs_peers`, `api_logs_operations`, `api_logs_columns`). |
| `config/version.php` | Версия приложения (`return '2.11';`). Показывается в шапке на всех страницах. При каждой заметной выкладке на git увеличивать. |
| `config/sftp_last_run.txt` | Одна строка — timestamp последней успешной SFTP-синхронизации. Обновляется после каждого запуска SftpSync (из process.php или sftp_sync.php). Используется для проверки интервала между синхронизациями. Не в git. |

---

## Ядро системы (core/)

| Файл | Описание |
|------|----------|
| `core/ParserInterface.php` | Интерфейс (контракт) парсера. Описывает три метода: `getSupplierFolder()` — имя папки в input/, `getSupplierName()` — человекочитаемое название поставщика, `parse($xmlFilePath)` — разбор XML и возврат массива ORDER. Любой новый парсер должен реализовать этот интерфейс. |
| `core/ParserManager.php` | Менеджер парсеров с авто-обнаружением. При создании сканирует папку parsers/, подключает все *.php, через рефлексию находит классы, реализующие ParserInterface, создаёт экземпляры и строит карту «имя папки → парсер». Файлы в parsers/constants/ не сканируются (подключаются из парсеров). Методы: getParser($folder), getRegisteredFolders(), getAllParsers(). |
| `core/Processor.php` | Оркестратор обработки. Читает настройки через SettingsStore (settings.json + local), проверяет интервал (isIntervalPassed), сначала glob(*.xml + *.json) по папкам поставщиков. Папки с выключенным xml_enabled пропускаются. Если файлов нет — 1С не опрашивается. Если файлы есть: ApiSender::isAvailable() (HEAD), затем для каждого файла вызов парсера → ReferenceManager::enrich() (подстановка UID) → saveJson → ApiSender::writeApiPayload() (копия payload в json_api/) → перемещение в Processed/ (в Error/ только при исключении; предупреждения справочников попадают в app.log и обработку не срывают) → проверка SendPolicy::checkOrder() (выключенный тип услуги → ApiSender::logSkipped(), SKIP в api_send.log, отправки нет) → при доступном API отправка через ApiSender. SUCCESS в app.log: `Файл … обработан -> NUMBER \| CARRIER \| TRAVELLER -> JSON: …` (formatOrderSuccessHint). Поддерживает multi-order (массив ORDER-ов из одного файла). Метод processSingleFile() — обработка одного файла (для webhook); при выключенном xml_enabled файл остаётся в папке; HEAD в 1С после успешного parse(). |
| `core/Logger.php` | Логгер app.log (INFO/WARNING/ERROR/SUCCESS), ротация 5 МБ. Методы: getLastLines, getLinesChunk; getFilteredLinesChunk (setup_logs); classifyLogChannel + getChannelLinesChunk(files|runs|service) — независимые чанки для трёх окон на index.php (service: «импорт…», справочники; drop: «нет новых файлов», «загружен парсер»); clear(). |
| `core/ExternalLog.php` | Журнал внешних обращений `logs/api_ext.log`. Методы: write($entry) — запись события (direction, peer, transport, operation, status, message, tech); getDisplayEntries(); collectFilters() — галки из журнала и ParserManager; labelParties() — отправитель и получатель для таблицы; labelTransport() — http → «API»; clear(). Новый поставщик или способ связи пишет сюда же, страница api_logs.php не меняется. Пароли и полные тела заказов не пишутся. |
| `core/ApiSender.php` | Отправка заказов в API 1С по HTTP. Конструктор принимает конфиг api, путь к logs/api_send.log и необязательную папку json_api/. Методы: isAvailable(); send() → prepareForApi() (плоские UID, CLIENT = null, AGENT = null, BOOKING_AGENT {CODE,NAME}, stripTicketPrefix() — трёхзначный код АК срезается, суффикс `-emd` у синтетического номера EMD сохраняется; explainOneCResponse/enrichLogEntryMessage — пояснения ошибок 1С (UID и др.); HTTP 2xx с ошибкой в теле → ERROR; POST JSON, Basic Auth, лог JSON Lines; writeApiPayload($orderData, $jsonFileName) — сохраняет результат prepareForApi() в json_api/ под тем же именем (prepareForApi идемпотентен, поэтому готовый payload можно прогонять повторно); logSkipped($jsonFileName, $sourceXml, $message) — запись SKIP в api_send.log без обращения к 1С (когда отправка запрещена настройками setup.suppliers); getLatestStatusByJsonFile() — карта json_file → {status, message, http_code} по последней финальной записи (OK/ERROR/SKIP) в api_send.log (для колонки «1С» на data.php). |
| `core/SendPolicy.php` | Галки поставщика из секции `setup` (после merge base+local). Методы: isXmlEnabled($folder) — обработка XML/JSON из папки; isSupplierEnabled($folder) — обмен через API (SFTP/PULL/webhook); getTypes(), getTypeLabels(), statusToType($status), isTypeEnabled($folder, $type), getSupplierFlags($folder), checkOrder($folder, $orderData), detectFolder($fileName), normalizeSuppliers($raw, $allowedFolders). Нет ключа — галка включена. |
| `core/SetupDiagnostics.php` | Диагностика для setup.php: HEAD к API 1С (ApiSender::isAvailable), короткое SFTP-подключение (SftpSync::testConnection), GET к SmartTravel PULL (Utils::curlWithProxy, timeout 3 с; любой HTTP-код > 0 — сеть жива), пробная запись файла `.setup_write_probe` в config/, logs/, json/, json_api/, input/moyagent/, input/smarttravel/, references/, references/import/. Папки не создаёт. Метод run($settings) → checks + счётчики ok/fail/skip. |
| `core/SetupDataExport.php` | ZIP-выгрузка серверных данных на ПК. `build($mode)`: `data` — references/*.json, текущие settings (`SettingsStore::load` в `config/settings.json`, плюс `settings.local.json` если есть), json/, json_api/, последние 100 файлов input по mtime; `full` — то же + весь input + logs. Живой settings.json на сервере не переписывается. Нужен ext-zip. Временный файл в temp/. |
| `core/SftpSync.php` | SFTP-клиент на cURL (libssh2). Конструктор: конфиг (host, port, login, password, remote_path, local_path), путь к sftp_sync.log. Методы: sync() — листинг *.xml, скачивание в local_path, перемещение на SFTP в Processed/; testConnection(), listRemoteXmlFiles(), downloadFile(), moveToProcessed(). Путь на SFTP: ~/remote_path/. Логирование и ротация лога (>5 МБ → .old). |
| `core/Utils.php` | Утилиты. Методы: generateUUID() — UUID v4; generateUUIDFromKey()/orderUID()/productUID() — стабильный UUID v5 от ключа (заказ от INVOICE_NUMBER, билет от номера; продажа и возврат одного билета совпадают); normalizeTicketNumber(); curlWithProxy(); ensureOwnership(); ensureDirectory(). |
| `core/SettingsStore.php` | Единая точка чтения/записи настроек: `load($basePath)` (base + local, миграция runtime), `saveLocalPatch($basePath, $patch)`, `extractRuntime()`, `deepMerge()`. Local-файл: `config/settings.local.json`. |
| `core/PullSync.php` | PULL-синхронизатор SmartTravel. Запрашивает данные с API SmartTravel (GET + Basic Auth + HTTP-прокси), сохраняет ответ в input/smarttravel/pull_*.json. Аналог SftpSync для REST API. Лог: logs/pull_sync.log. |
| `core/ReferenceManager.php` | Менеджер справочников. loadReference, findByCode (aliases + resolveEntryUid: uid или uid_test по references.uid_profile), findAgentByName, buildAgentObject (ненайденный агент → UNKNOWN_AGENT_CODE «999» / «Агент не найден»), enrich (ORDER.CLIENT = null; SERVICE_CLASS собирается без обращения к справочнику — {UID:"", CODE, NAME} по коду класса, поэтому WARNING'ов по service_classes нет), syncReference/syncAll, getAvailableTypes. |
| `core/ReferenceImporter.php` | Импорт справочников из выгрузок 1С. Читает файлы из `references/import/` (JSON в .txt, UTF-8 с BOM или CP1251), нормализует записи в `{uid, code, name, aliases}` и перезаписывает `references/*.json`. Карта соответствия — getImportMap() (currencies, airlines, airports, agents, cities, countries), мапперы mapCurrency/mapAirline/mapAirport/mapAgent/mapCity/mapCountry. Отдельно importContractorRefs() собирает suppliers.json и clients.json из «Контрагенты.txt»: файл на десятки мегабайт читается потоково (streamJsonRows — разбор по балансу фигурных скобок), из него берутся только контрагенты из белого списка getContractorRefMap() и ручные записи с пустым uid (им UID дозаполняется); остальные записи справочника сохраняются (readReference + слияние), первым элементом пишется запись-подсказка. Пропускает записи без кода и дубликаты по коду. importAll() — все типы; cleanupImportFiles() — удаляет *.txt из import/ после успеха (вызывается из api.php). Результат по каждому справочнику: status (ok/skipped/error), file, count, skipped, message. |
| `core/TestOrder.php` | Случайный тестовый заказ (авиа, ЖД, EMD, отель) для кнопки на data.php. Данные из references, пассажир «Тестов Тест Тестович», сумма до 1000 руб., 1–3 сегмента. Аэропорты vs вокзалы: капслок / «ЖД» / «вокзал» → ЖД. Имя файла `test_{папка}_….json`. После отправки api.php пишет SUCCESS в app.log («Обработка файлов»). |
| `core/DataTableHelpers.php` | Вспомогательные функции для страницы данных и API data_rows: formatRstlsDate($date), formatAgent($agent), formatRefValue($value, $prefer) — приведение поля справочника (объект `{UID, CODE, NAME}` после enrich или строка в старых JSON) к строке для таблицы, buildRowsFromJsonFile($filePath) — возвращает массив строк таблицы из одного JSON-файла заказа (один продукт = одна строка). Подключается из data.php и api.php при action=data_rows. |

---

## Парсеры (parsers/)

| Файл | Описание |
|------|----------|
| `parsers/MoyAgentParser.php` | Парсер поставщика «Мой агент» (авиабилеты + EMD). Папка: input/moyagent/. Формат XML: корень order_snapshot. Операции: TKT (продажа), REF/RFND/CANX (возврат/аннуляция), EXCH (обмен). Поддерживает конъюнкции (emd_ticket_doc main_prod_id и скрытые конъюнкции по признакам fare=0, 0 сегментов, tkt_number ±1..9). EMD — отдельные продукты в PRODUCTS[]: либо из emd_ticket_doc, либо из явной таксы `air_tax code="EMD"` (явная такса EMD без своего номера или с номером билета остаётся на билете с EMD_NAME; другой номер emd_ticket_doc — отдельный продукт). Пустой air_seg без аэропортов не сегмент: нулевой бланк ±1…9 склеивается с билетом. Без air_ticket_doc TKT продукт не создаётся (бронь). Использует MoyAgentConstants для маппинга типов пассажиров, пола, документов, классов, GDS, типа перелёта и т.д. Поля PAYMENTS: тип INVOICE/TICKET и RELATED_TICKET_NUMBER — из xml->payments; сумма INVOICE = fare+taxes продукта (не payment@amount заказа — там уже включён service_fee, он уходит в COMMISSIONS). Даты в купонах: DEPARTURE_DATE (8) + DEPARTURE_TIME (6, HHmmss) + ARRIVAL_DATE + ARRIVAL_TIME. NUMBER берётся as-is из XML (air_ticket_doc[@tkt_number]). |
| `parsers/constants/MoyAgentConstants.php` | Справочник констант для MoyAgentParser. Статические методы возвращают массивы маппингов: getPassengerTypes(), getGenderMap(), getDocTypes(), getCabinClassMap(), getTypeIdMap(), getFlightTypeMap(), getGdsMap(), getSegmentStatusMap(), getTicketCreditFopCodes() и др. Используются для преобразования кодов из XML в читаемые названия и коды RSTLS. |
| `parsers/DemoHotelParser.php` | Демо-парсер отелей (шаблон для новых парсеров). Папка: input/demo_hotel/. Формат XML: корень hotel_order, секции order и booking. Возвращает ORDER с PRODUCT_TYPE код 000000003 (Отельный билет). Содержит пошаговые комментарии, как добавить нового поставщика. |
| `parsers/SmartTravelParser.php` | Парсер SmartTravel (РЖД-ЦПР). Папка: input/smarttravel/. Формат JSON. Один файл для PUSH и PULL: определяет режим по ключам (Orders=PULL, OrderItem=PUSH). PUSH → один ORDER, PULL → массив ORDER-ов. Маппинг ЖД-полей (бланки, маршруты, пассажиры, комиссии, возвраты). PRODUCT_TYPE: 000000002 (ЖДбилет). В отправке CARRIER — UID «РЖД — ЦИФРОВЫЕ ПАССАЖИРСКИЕ РЕШЕНИЯ». Если в бланке есть ServicePrice или AdditionalPrice, TAXES делятся на тариф и SERVICE (НДС 20% на сервисе). |
| `parsers/constants/SmartTravelConstants.php` | Справочник констант SmartTravel: маппинги OperationType, Sex, DocumentType, CarType, BlankStatus, ServiceType, PassengerCategory (из PDF таблиц 5-12, 21). Содержит таблицы транслитерации (кириллица→латиница, диакритика→ASCII) и метод transliterate() (не используется по умолчанию). |

---

## Веб-интерфейс и точки входа

| Файл | Описание |
|------|----------|
| `index.php` | Панель управления. Настройки + журнал из трёх окон сверху вниз («Обработка файлов» / «История запусков» / «Служебные»). В шапке справа квадратная шестерёнка ⚙ → setup.php. В строке статуса справа — дата последнего импорта справочников. Подключает style.css и app.js; логи через api.php?action=logs&channel=… с независимым infinite scroll. |
| `data.php` | Страница обработанных заказов. Вкладки по парсерам (список из ParserManager); данные подгружаются через api.php?action=data_rows (GET: supplier, offset, limit, sort, dir). Первая загрузка и «Загрузить ещё» — порциями по 50 файлов; кеш по вкладке в памяти. Таблица 71 колонка (0=🔄, 1=1С ✓/✗/–, 2…70 данные), рендер строк в JS из ответа data_rows (`api_status`/`api_message`). После resend `updateApiStatusIcon` обновляет ячейку без перезагрузки. Сортировка (дата выписки/загрузки), фильтр по колонкам, кнопка «Выгрузить в XLSX», кнопка «Очистить таблицу» (clear_json), кнопка 🔄 (resend). Клик по имени файла открывает модальное окно «JSON для 1С». В заголовке — дата `references.last_import` («Справочники: …» / «не загружались»). Подключает Logger, ParserManager, style.css и встроенный JS. |
| `api_logs.php` | Страница журнала внешних обращений (1С и поставщики). Читает logs/api_ext.log и старые записи api_send.log. Колонки универсальные: отправитель, получатель, система, способ связи (HTTP подписан «API»), «Что произошло», «Тех. информация». Галки «Система», «Что сделали» и «Колонки» сохраняются в settings.local.json (`save_prefs`). Для ERROR отправки заказа в 1С — галочка «Обработано». Встроенный JS, автообновление 10 с. Подключает style.css. |
| `setup.php` | Страница настроек под паролем (settings.setup.password, `$_SESSION['setup_auth']`). Справочники: «📚 Загрузить справочники» (выбор нескольких .txt с диска) и «Из папки на сервере» (import/ без upload) → api.php?action=import_references; дата last_import и лимиты PHP upload/post. Три блока по поставщикам: обработка XML из папки, обмен через API, отправка в 1С (sale/refund/exchange) + «Сохранить». Журнал настроек (setup_logs), диагностика, ZIP-выгрузки. Встроенный ES5-скрипт, style.css. |
| `api.php` | AJAX API для веб-интерфейса. Один вход: GET-параметр action. Действия: logs (GET: offset, limit, channel=files|runs|service) — чанк app.log; с channel — только строки канала; run (POST) — runProcessing(true), в ответе sftp_status, sftp_skipped; settings (GET/POST) — чтение/запись config/settings.json (interval, data_column_order); clear_logs (POST); clear_json (POST) — чистит json/ и json_api/; resend (POST) — file + source (json — из json/ с обновлением копии в json_api/, api — отправка json_api/ как есть); api_json (GET) — payload для 1С из json_api/, при отсутствии собирается из json/; save_api_json (POST) — сохранение отредактированного payload с проверкой json_decode; data_rows (GET) — supplier (обязательно), offset, limit, sort, dir — возвращает rows, total_files, has_more; к строкам мержит api_status/api_message/api_http_code из ApiSender::getLatestStatusByJsonFile(); sync_references (POST) — ручная синхронизация справочников через ReferenceManager::syncAll(); import_references (POST, сессия Setup) — гибрид: multipart .txt в import/ и/или уже лежащие файлы → ReferenceImporter::importAll(), в ответе message, imported (число справочников), rows (число записей), results (детали по каждому); setup_get (GET) и setup_save (POST: suppliers) — поставщики от ParserManager и галки отправки в 1С, запись в settings.json → setup.suppliers; setup_save сравнивает новые галки со старыми и пишет в app.log по строке на каждое изменение («Setup: «МА авиа» — снята галка «Возвраты»…»), в ответе — число изменений; оба действия требуют сессию setup.php ($_SESSION['setup_auth']), иначе HTTP 403; setup_logs (GET: offset, limit 1..200) — журнал настроек: строки app.log по подстрокам setup / отправка отключена / import_references / импорт / справочник, отдельным case без ParserManager (он пишет в app.log «Загружен парсер…», а журнал опрашивается раз в 3 с), тоже требует сессию setup.php; setup_diagnostics (GET) — сеть (1С, SFTP, SmartTravel) и пробная запись в рабочие папки, в app.log одна строка «Setup: диагностика — OK: N, FAIL: M, SKIP: K», сессия setup.php; setup_export_data (GET mode=data|full) — ZIP для ПК (данные или полный клон), ответ application/zip, сессия setup.php. Подключает process.php, Logger, DataTableHelpers (для data_rows), ParserManager и SendPolicy (для setup_get/setup_save), SetupDiagnostics, SetupDataExport. |
| `process.php` | Точка входа конвейера обработки. Определяет BASE_DIR при первом подключении. Содержит функции: runSftpSync($force), runPullSync($force) (SmartTravel PULL API), syncReferences() (синхронизация справочников при auto_sync=true), runProcessing($force) — последовательно: SFTP → PULL → syncReferences → Processor. Результат дополняется полями sftp_*, pull_*. CLI: php process.php; веб: из api.php при action=run. |
| `webhook.php` | Универсальный приёмник PUSH-уведомлений. URL: webhook.php?supplier=smarttravel. Если обмен через API выключен — HTTP 403. Принимает POST с JSON, проверяет Basic Auth (если включено), сохраняет в input/{supplier}/webhook_*.json. Если обработка XML из папки включена — вызывает Processor->processSingleFile(), иначе файл остаётся в папке. Лог: logs/webhook.log. |
| `sftp_sync.php` | Автономная точка входа только для SFTP-синхронизации. Читает config/settings.json, секцию sftp; при enabled и (force или истёк интервал) создаёт SftpSync и вызывает sync(), обновляет sftp_last_run.txt. Запуск: CLI (php sftp_sync.php [--force]) или браузер (sftp_sync.php?force=1). Вывод: в CLI — текст, в браузере — JSON с полями status, downloaded, errors, files, timestamp. Вспомогательная функция logAndExit() для вывода ошибки в лог и завершения с кодом 1. |
| `test.php` | Автотесты парсеров (MoyAgent + SmartTravel). Подключает MoyAgentParser, SmartTravelParser. Массивы expectations: XML-фикстуры для MoyAgent, JSON-фикстуры для SmartTravel. Прогоняет фикстуры через parse(), сравнивает результат, считает passed/failed. Режимы: веб (HTML) и CLI (php test.php). |

---

## Фронтенд (assets/)

| Файл | Описание |
|------|----------|
| `assets/style.css` | Общие стили проекта (BEM-нотация): шапка, навигация, панель, кнопки, логи (в т.ч. `log-line--setup` — изменения галок отправки), диагностика на Setup (`diag-row--ok/fail/skip`), таблица данных, футер, компактный layout. Используется на index.php, data.php, api_logs.php, setup.php, test.php. |
| `assets/app.js` | Логика index.php: три панели журнала (channel files/runs/service), независимый infinite scroll и poll; настройки, run, автообработка, clear_logs. Импорт справочников — на setup.php. |
| `assets/xlsx.full.min.js` | Минифицированная библиотека SheetJS для экспорта таблицы в XLSX. Подключается на data.php как запасной вариант (fallback), если CDN недоступен. |

---

## Тесты (tests/)

| Файл | Описание |
|------|----------|
| `tests/fixtures/125358843227.xml` | Фикстура: продажа, 1 билет, 2 сегмента SVO→KZN→SVO. Проверки: базовые поля, комиссии CLIENT/VENDOR, даты купонов. |
| `tests/fixtures/125358829987.xml` | Фикстура: продажа, 3 билета, 3 пассажира. Проверки: all_travellers, all_tickets. |
| `tests/fixtures/125358832021.xml` | Фикстура: продажа с EMD (отдельный продукт), MXP→CDG, EUR→RUB. |
| `tests/fixtures/125358832769.xml` | Фикстура: возврат REF, штраф 3500. Проверки: REFUND, PENALTY, refund_amount. |
| `tests/fixtures/125359005865.xml` | Фикстура: 5 авиа + 5 EMD, SVO→AUH→SVO. Проверки: BOOKING_AGENT, AGENT, all_travellers, all_tickets. |
| `tests/fixtures/125358954718.xml` | Фикстура: возврат + 2 EMD с номерами и ненулевой суммой, penalty 5060. |
| `tests/fixtures/125359052102.xml` | Фикстура: продажа со скрытой конъюнкцией (без emd_ticket_doc), VKO→TIV. Проверки: conj_count=2. |
| `tests/fixtures/1253510791958.xml` | Фикстура: продажа с явной таксой `air_tax code="EMD"` без emd_ticket_doc, FCO→OLB. Проверки: 2 продукта (билет на тариф + EMD `8400218640-emd`), all_tickets. |
| `tests/fixtures/1253510791896.xml` | Фикстура: продажа PC, такса EMD рядом с таксой ALL, 13-значный номер билета, VKO→SAW→GVA. Проверки: на билете остаются тариф и ALL, EMD уходит отдельно. |
| `tests/fixtures/1253510693429.xml` | Фикстура: возврат с явной таксой EMD, FCO→OLB. Проверки: refund_amount без EMD, второй продукт — EMD-возврат. |
| `tests/fixtures/smarttravel_push_railway.json` | Фикстура SmartTravel PUSH: ЖД покупка, 1 бланк, Москва→С-Петербург. Проверки: invoice_number=51978, traveller=ИВАНОВ ИВАН, carrier=ЗАО ТК "ГСЭ", fare=9481.7, комиссии CLIENT/VENDOR. |

---

## Логи (logs/)

| Файл | Формат | Описание |
|------|--------|----------|
| `logs/app.log` | Текстовый, строки вида `[Y-m-d H:i:s] [LEVEL] message` | Основной лог: запуски обработки, результаты парсинга, ошибки, предупреждения. Ротация при размере >5 МБ. |
| `logs/api_send.log` | JSON Lines (каждая строка — JSON-объект) | Каждая попытка отправки в API 1С: timestamp, status, json_file, source_xml, http_code, response, message. Нужен для значка «1С» на data.php. |
| `logs/api_ext.log` | JSON Lines | Все внешние обращения: 1С, поставщики, входящие уведомления. Поля: timestamp, direction, peer, transport, operation, status, message, tech, response. |
| `logs/sftp_sync.log` | Текстовый, тот же формат что app.log | Лог SFTP-синхронизации: подключение, список файлов, скачивание, перемещение. Ротация >5 МБ. |
| `logs/pull_sync.log` | Текстовый, тот же формат что app.log | Лог PULL-синхронизации SmartTravel: запросы к API, скачанные файлы, ошибки. Ротация >5 МБ. |
| `logs/webhook.log` | Текстовый, тот же формат что app.log | Лог входящих webhook-уведомлений: авторизация, сохранение файлов, обработка. Ротация >5 МБ. |

---

## Справочники (references/)

Все `references/*.json` **вне git** (gitignore): на сервере свои после импорта, на ПК — ручной перенос. В репозитории — `references/.gitkeep` и `references/import/.gitkeep`.

| Файл | Описание |
|------|----------|
| `references/import/` | Выгрузки 1С (.txt). Попадают сюда с диска через Setup (multipart) или кладутся на сервер вручную (крупные файлы). После успешного импорта `*.txt` удаляются. Читает ReferenceImporter: Валюты, АвиаКомпании, АэропортыСтанцииЖД, Агенты/Пользователи, Города, Страны, Контрагенты (~24 МБ, потоково). |
| `references/suppliers.json` | Справочник поставщиков: `[{uid, uid_test?, code, name, code_1c, code_mom, inn}]`. code = folder парсера (moyagent, smarttravel). `uid` — прод, `uid_test` — тестовая 1С (включается через `references.uid_profile=test` в settings.json). Собирается из Контрагенты.txt; ручные поля вроде uid_test сохраняются при повторном импорте. |
| `references/clients.json` | Справочник клиентов: `[{uid, code, name, code_1c, code_mom, inn}]`. Содержит «РС ТЛС ООО» с code=`rstls` — справочно: в ORDER.CLIENT уходит null. Собирается из Контрагенты.txt, формат и подсказка как у suppliers.json. |
| `references/agents.json` | Справочник агентов: `[{uid, code, name, aliases}]`. uid всегда пуст (в 1С его нет), code = код агента из 1С (022), name = ФИО, aliases = альтернативные написания (логин латиницей). Используется для AGENT и BOOKING_AGENT. |
| `references/airports.json` | Справочник аэропортов и ЖД-вокзалов: `[{uid, code, name}]`. code = IATA-код (SVO, NHA) или числовой код станции. |
| `references/airlines.json` | Справочник авиакомпаний: `[{uid, code, name}]`. code = IATA-код (SU, S7). |
| `references/service_classes.json` | Справочник классов обслуживания: `[{uid, code, name}]`. code = однобуквенный код (A, Y, C, F). Не импортируется — в выгрузке 1С нет UID. |
| `references/currencies.json` | Справочник валют: `[{uid, code, name, aliases}]`. code = наименование из 1С (RUB, TL, «руб.»), aliases = синонимы для поиска («руб.» → RUB). |
| `references/cities.json` | Справочник городов: `[{uid, code, name, country_uid}]`. code = КодМОМ (IATA-код города PLD или числовой 1552997), при пустом — внутренний код 1С. country_uid — ссылка на страну. Импортируется из Города.txt, в enrich() пока не используется. |
| `references/countries.json` | Справочник стран: `[{uid, code, name, full_name}]`. code = КодАльфа2 (RU), при пустом — КодАльфа3 (RUS); записи без буквенного кода пропускаются. Импортируется из Страны.txt, в enrich() пока не используется. |

---

## Документация (docs/)

| Файл | Описание |
|------|----------|
| `docs/CURRENT_STAGE.md` | Текущее состояние проекта: описание, стек, структура, архитектура, формат ORDER, парсеры, API, SFTP, веб-интерфейс, известные проблемы, последние изменения. Обновляется после значимых правок (контекст для разработки и AI). |
| `docs/CHANGELOG_AI.md` | История изменений, внесённых с участием AI: дата, запрос пользователя, что сделано, изменённые файлы, принятые решения. |
| `docs/structure.md` | Этот файл — подробное описание структуры проекта и всех файлов. |
| `docs/SisPrompt.md` | Системный промпт для веб-версии нейросетей: краткий контекст проекта, стек, структура, pipeline, формат ORDER, критические правила. |
| `docs/SisPrompt.txt` | UTF-8 копия `docs/SisPrompt.md`. Обновляется `php scripts/sync-docs-to-txt.php` из корня проекта. |
| `docs/CURRENT_STAGE.txt` | UTF-8 копия `docs/CURRENT_STAGE.md`. |
| `docs/CHANGELOG_AI.txt` | UTF-8 копия `docs/CHANGELOG_AI.md`. |
| `docs/structure.txt` | UTF-8 копия `docs/structure.md`. |

## Корень проекта (прочее)

| Файл | Описание |
|------|----------|
| `scripts/sync-docs-to-txt.php` | Копирует четыре `docs/*.md` в одноимённые `docs/*.txt`. Запуск из корня: `php scripts/sync-docs-to-txt.php`. |
| `nextstep.md` | План улучшений и оптимизации, следующие шаги с пояснениями, подробная инструкция по подключению новых поставщиков через API. |
| `README.md` | Краткое описание проекта для людей (если есть). |
| `migration.md` | Документ миграции (если есть). |
| `.gitignore` | Исключения для Git: `references/*.json` (актуальные справочники), `references/import/*`, input/ (кроме test.xml и `.gitkeep`), json/, json_api/, логи, `config/sftp_last_run.txt`, `config/settings.local.json`, `.cursor/`, `debug-*.log`. **Не** исключает `config/settings.json` — он в репозитории с паролями. |

---

## Зависимости

- **PHP:** 7.0+ (совместим с 8.x). Синтаксис без type hints, array() вместо [].
- **Расширения PHP:** ext-simplexml (встроенное), ext-curl (обязательно; с поддержкой SFTP/libssh2 для SftpSync), ext-json (встроенное), ext-mbstring (рекомендуется).
- **Внешние:** Без Composer, без фреймворков, без БД. Фронтенд: vanilla JS (ES5), fetch API, CSS3.
