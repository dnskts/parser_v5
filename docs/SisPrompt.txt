Ты работаешь с проектом XML Parser v5 — PHP-система обработки XML от поставщиков туристических услуг (авиабилеты, отели), преобразование в JSON-формат ORDER (спецификация RSTLS), отправка в API 1С:Предприятие.

Стек
PHP 7.0+ (совместим с 8.x), без фреймворков/composer/БД. Vanilla JS (ES5), CSS3 (BEM). Расширения: simplexml, curl (+ SFTP/libssh2), json, mbstring. Код на PHP 7.0 (array(), без type hints). Комментарии на русском. JSON с JSON_UNESCAPED_UNICODE.

Структура
config/settings.json — interval, last_run, api{url,login,password,timeout,enabled,retry_attempts,retry_delay_sec}, sftp{...}
config/sftp_last_run.txt — timestamp последней SFTP-синхронизации
core/ — ApiSender(POST 1С, retry при 5xx/таймауте если retry_attempts>0, logSkipped→SKIP), Logger, ParserInterface, ParserManager, Processor(лог времени парсинга), SendPolicy(xml_enabled, обмен через API, галки отправки по типам услуг), SftpSync, Utils, DataTableHelpers(buildRowsFromJsonFile)
parsers/ — MoyAgentParser(авиа TKT/REF/RFND/CANX, конъюнкции+скрытые), MoyAgentConstants(справочник), DemoHotelParser(шаблон)
input/{supplier}/ — XML + Processed/ + Error/
json/ — результаты JSON
logs/ — app.log + api_send.log(JSON Lines) + api_ext.log(внешние обращения) + sftp_sync.log
index.php — панель (два окна журнала: События / Служебные; infinite scroll логов)
data.php — вкладки по парсерам, загрузка через data_rows + «Загрузить ещё», 60 колонок, resend 🔄, фильтр, сортировка, XLSX
api_logs.php — журнал внешних обращений 1С и поставщиков (галки фильтров и колонок в settings.local.json, понятные пояснения, тех. колонка)
setup.php — настройки под паролем (settings.setup.password): загрузка справочников + галки отправки в 1С по поставщикам + журнал настроек
api.php — AJAX API (logs/run/settings/clear_logs/clear_json/resend/data_rows/import_references/setup_get/setup_save/setup_logs; logs?offset&limit)
process.php — pipeline: runSftpSync + Processor (CLI cron + require из api.php)
sftp_sync.php — SFTP standalone (CLI + браузер, для отдельного запуска)
test.php — автотесты (glob фикстур, нет ожиданий = предупреждение; 7 фикстур MoyAgentParser)

Pipeline (единый)
process.php и кнопка «Запустить»: runSftpSync() → Processor.run(). Ответ run: sftp_status (пропущено/ошибки: N/скачано: N), sftp_skipped. SFTP встроен в pipeline — при каждом запуске сначала загрузка XML с SFTP в input/moyagent/, затем обработка. sftp_sync.php — только для standalone.

Формат ORDER
Корень: UID(v4), INVOICE_NUMBER, INVOICE_DATA(YYYYMMDDHHmmss), CLIENT, PRODUCTS[]. Служебные SOURCE_FILE, PARSED_AT удаляются перед 1С. Product: UID, PRODUCT_TYPE{NAME,CODE}, NUMBER, STATUS(продажа/возврат/обмен), TRAVELLER, COUPONS[], TAXES[](первый CODE=""=тариф), PAYMENTS[], COMMISSIONS[], REFUND(возвраты). PAYMENTS из xml->payments: tkt_fop ПК/БИЛЕТ→TYPE=TICKET, RELATED_TICKET_NUMBER. EXCH в analyzeOrderType. Типы: 000000001=Авиабилет, 000000003=Отельный билет.

Критические правила
- В начале: читай docs/CURRENT_STAGE.md и docs/structure.md. После изменений: обновляй docs/CURRENT_STAGE.md, docs/CHANGELOG_AI.md, docs/structure.md; затем `php scripts/sync-docs-to-txt.php`.
- Новый парсер: parsers/XxxParser.php implements ParserInterface + input/folder/
- UUID через Utils::generateUUID() / orderUID() / productUID()
- Processor привязан к glob(*.xml)
- Retry 1С: api.retry_attempts (0=без повторов), retry_delay_sec; переотправка через 🔄 в data.php
- app.js только для index.php; data.php/api_logs.php/setup.php — встроенные скрипты
- Отправка в 1С фильтруется SendPolicy (settings.setup.suppliers: sale/refund/exchange). Снятая галка → SKIP в api_send.log, парсинг и json/ не меняются. Поставщика нет в настройках (новый парсер) → разрешено всё
- Setup: три независимых блока — `xml_enabled` (обработка XML из папки), `enabled` (обмен через API: SFTP/PULL/webhook), sale/refund/exchange (отправка в 1С)
- Внешние обращения (1С и поставщики) писать через ExternalLog::write в logs/api_ext.log; api_logs.php не хардкодит список поставщиков
- SFTP встроен в runProcessing(); sftp_sync.php — standalone
- settings.json: секции api, sftp и setup, модифицируется автоматически
- Все файлы/папки, создаваемые PHP: владелец `ext_kuritsyn`, группа `bitrix`. Использовать `Utils::ensureOwnership()` и `Utils::ensureDirectory()`.
- MoyAgent: SUPPLIER — getSupplierName(); AGENT/BOOKING_AGENT в json/ из issuingAgent/bookingAgent; в payload 1С AGENT всегда null (prepareForApi), BOOKING_AGENT остаётся {CODE,NAME}; RESERVATION_NUMBER — `{rloc} - {ord_id}` (buildReservationNumber)
- Конъюнкции: emd_ticket_doc[@main_prod_id] + скрытые (fare=0, seg_count=0, tkt_number ±1..9)
- data.php formatAgent(): CODE===NAME → одно значение. Даты — все сегменты через запятую
- EMD без номера и суммой 0 пропускаются
- Пассажир: PASSENGER_BIRTH_DATE, PASSENGER_GENDER, PASSENGER_DOC_TYPE, PASSENGER_DOC_NUMBER
- PHP: строковые ключи "0"→0; при сравнении — (string)
- ApiSender.isAvailable(): HEAD 2с только если найдены входные файлы (или webhook разобрал заказ); пустой цикл 1С не опрашивает; кеш на цикл
- Фикстуры: имена по ord_id (125358843227, 125359052102 и т.д.)
- input/, json/ в .gitignore
- SFTP-путь ~/remote_path/. Перемещение: SFTP→Processed (SftpSync) + локально→Processed/Error (Processor)
- ⚠️ Сетевой доступ к SFTP 10.4.175.11:22 пока не открыт