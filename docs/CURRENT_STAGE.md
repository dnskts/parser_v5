# XML Parser v5 — Текущее состояние

**Последнее обновление:** 2026-12-23
**Обновлено после:** шапка — шестерёнка настроек справа; дата справочников в строке статуса. Версия 2.11

---

## 1. Общее описание проекта

**XML Parser v5** — система обработки файлов от поставщиков туристических услуг (авиабилеты, ЖД, отели) с преобразованием в единый JSON-формат **ORDER** по спецификации **RSTLS** и отправкой во внешний API **1С:Предприятие**.

**Статистика проекта:**
- 24 PHP-файла, ~6 200 строк PHP-кода
- 2 фронтенд-файла (JS + CSS), ~980 строк
- Итого: ~6 900 строк кода
- 3 парсера (MoyAgent — авиа, SmartTravel — ЖД, DemoHotel — шаблон)
- 11 тестовых fixture-файлов (10 XML + 1 JSON) в `tests/fixtures/`

Ключевые возможности:
- Автоматическое обнаружение парсеров (plug-and-play)
- Обработка по расписанию (cron) и вручную через веб-интерфейс
- Поддержка операций: продажа, возврат (REF/RFND), аннуляция (CANX)
- Группировка конъюнкционных бланков (emd_ticket_doc + air_ticket_doc)
- **EMD из явной таксы:** если EMD пришёл таксой `air_tax code="EMD"` без собственного `emd_ticket_doc`, он выделяется в отдельный продукт с номером `{билет}-emd` и суммой только по таксе
- Отправка заказов в API 1С с логированием
- Повторная отправка из веб-интерфейса
- **Страница Setup (пароль):** загрузка справочников + галки «продажи / возвраты / обмены» по каждому поставщику — отключённый тип в 1С не отправляется
- **SFTP-синхронизация встроена в обработку:** загрузка XML с сервера поставщика при каждом запуске (кнопка «Запустить» и автообработка)
- **SmartTravel PUSH+PULL:** приём ЖД-данных от SmartTravel (РЖД-ЦПР) через webhook (PUSH) и REST API с прокси (PULL), единый парсер для обоих режимов
- Данные документов пассажиров: дата рождения, пол, тип документа, номер документа, **страна и срок действия**, отчество
- Контакты клиента на уровне заказа: **CONT_EMAIL/CONT_PHONE/CONT_NAME**
- Справочник констант (parsers/constants/): типы пассажиров, пол, классы, type_id, GDS, типы перелёта, статусы сегментов
- Веб-панель управления с логами в реальном времени

---

## 2. Технологический стек

- **Backend:** PHP 7.0+ (совместим с PHP 8.x), без фреймворков
- **Frontend:** Vanilla JS (ES5, fetch API), CSS3
- **База данных:** Отсутствует — файлы (JSON, XML, текстовые логи)
- **Расширения PHP:** `ext-simplexml`, `ext-curl` (с поддержкой SFTP/libssh2), `ext-json`, `ext-mbstring`
- **Внешние зависимости:** Нет (composer не используется)
- **Внешний API:** 1С:Предприятие HTTP-сервис `CRM_Exchange/Order`
- **SFTP:** cURL + libssh2 (встроенная поддержка, без ext-ssh2)

---

## 3. Структура проекта
parser_v5/
├── docs/                     — контекст для людей и AI: CURRENT_STAGE, CHANGELOG_AI, structure, SisPrompt (.md + зеркала .txt)
├── config/
│   ├── settings.json         — в git: api/sftp/пароли, дефолты setup; runtime (галки, last_run, interval, колонки) → settings.local.json
│   ├── settings.local.json   — НЕ в git: setup.suppliers, last_run, interval, data_column_order, tab_order, last_import (SettingsStore)
│   └── sftp_last_run.txt     — timestamp последней SFTP-синхронизации
├── references/               — справочники для подстановки UID (заполняются импортом из 1С, вручную или через API 1С)
│   ├── import/               — выгрузки 1С «как есть» (кладутся вручную раз в месяц, в .gitignore)
│   ├── suppliers.json        — поставщики (2 записи из Контрагенты.txt + подсказка для ручного дополнения)
│   ├── clients.json          — клиент «РС ТЛС ООО» (code=rstls), справочно: в ORDER.CLIENT уходит null
│   ├── agents.json           — агенты (AGENT + BOOKING_AGENT), code вместо UID
│   ├── airports.json         — аэропорты и ЖД-вокзалы (IATA / код станции)
│   ├── airlines.json         — авиакомпании (IATA)
│   ├── service_classes.json  — классы обслуживания (не импортируются: в 1С нет UID)
│   ├── cities.json           — города (КодМОМ, ссылка на страну); в enrich пока не используются
│   ├── countries.json        — страны (КодАльфа2/КодАльфа3); в enrich пока не используются
│   └── currencies.json       — валюты (ISO)
├── core/
│   ├── SettingsStore.php     — load/merge settings.json + settings.local.json; saveLocalPatch; миграция runtime при первом load
│   ├── ApiSender.php         — HTTP POST в 1С, Basic Auth, prepareForApi (плоские UID), лог в api_send.log, getLatestStatusByJsonFile()
│   ├── ExternalLog.php       — журнал внешних обращений logs/api_ext.log: 1С, поставщики, входящие; страница «Логи API»
│   ├── Logger.php            — app.log (INFO/WARNING/ERROR/SUCCESS), ротация 5МБ→.old
│   ├── ParserInterface.php   — контракт: getSupplierFolder(), getSupplierName(), parse()
│   ├── ParserManager.php     — auto-discovery: сканирует parsers/.php, рефлексия
│   ├── Processor.php         — оркестратор: glob(*.xml+*.json)→parse→enrich→saveJson→send→move + processSingleFile()
│   ├── SendPolicy.php        — галки поставщика: xml_enabled, enabled (API), sale/refund/exchange; checkOrder(), detectFolder()
│   ├── SetupDiagnostics.php  — диагностика для setup.php: сеть (1С/SFTP/SmartTravel) и пробная запись в рабочие папки
│   ├── SetupDataExport.php   — ZIP выгрузка серверных данных на ПК (mode=data|full)
│   ├── ReferenceManager.php  — менеджер справочников: загрузка, поиск, обогащение ORDER полями UID, синхронизация через API 1С
│   ├── ReferenceImporter.php — импорт выгрузок 1С из references/import/ в references/*.json
│   ├── SftpSync.php          — SFTP-клиент: подключение, листинг, скачивание, перемещение
│   ├── PullSync.php          — PULL-синхронизатор SmartTravel: GET + Basic Auth + HTTP-прокси
│   ├── Utils.php             — Utils::generateUUID() (v4), generateUUIDFromKey()/orderUID()/productUID() (v5, стабильные), normalizeTicketNumber(), curlWithProxy(), ensureOwnership(), ensureDirectory()
│   └── DataTableHelpers.php — buildRowsFromJsonFile(), formatRstlsDate(), formatAgent() для data.php и api data_rows
├── parsers/
│   ├── constants/
│   │   ├── MoyAgentConstants.php — справочник констант и маппингов (авиа)
│   │   └── SmartTravelConstants.php — справочник констант SmartTravel (ЖД) + транслитерация
│   ├── MoyAgentParser.php    — «МА авиа» (Мой агент) авиа V5 (TKT/REF/RFND/CANX + конъюнкции)
│   ├── SmartTravelParser.php — SmartTravel (ЖД) — PUSH + PULL в одном парсере
│   └── DemoHotelParser.php   — шаблон отелей
├── input/{supplier}/         — XML/JSON (подпапки Processed/, Error/). Поставщики: moyagent, smarttravel, demo_hotel
├── json/                     — результаты после enrich() ({folder}_{name}_{Ymd_His}.json), источник таблицы data.php; в git только .gitkeep
├── json_api/                 — те же имена файлов, но payload ровно в том виде, в каком уходит в 1С (после prepareForApi()); в git только .gitkeep
├── logs/                     — app.log + api_send.log + api_ext.log + sftp_sync.log + pull_sync.log + webhook.log
├── tests/fixtures/           — 7 XML + 1 JSON фикстура для MoyAgent и SmartTravel
├── index.php                 — панель управления (app.js, AJAX)
├── data.php                  — таблица заказов: вкладки по парсерам, data_rows, «Загрузить ещё», 71 колонка (🔄 + 1С ✓/✗ + данные); дата references.last_import
├── api_logs.php              — логи API (HTML + AJAX к себе)
├── setup.php                  — страница настроек под паролем: загрузка справочников + галки отправки в 1С по поставщикам
├── api.php                   — AJAX API (…/setup_get/setup_save/setup_logs/setup_diagnostics/setup_export_data)
├── process.php               — точка входа pipeline (CLI cron + require из api.php), SFTP + PULL + syncReferences + Processor
├── webhook.php               — приёмник PUSH-уведомлений (POST JSON → input/{supplier}/ → Processor)
├── sftp_sync.php             — точка входа SFTP-синхронизации (CLI cron + браузер)
├── test.php                  — автотесты парсеров (Web + CLI)
└── assets/                   — app.js (только для index.php), style.css (общий)



---

## 4. Архитектура и взаимосвязи

### 4.1. Полный pipeline обработки (с SFTP)
[cron] php process.php    [Web UI] index.php → кнопка «Запуск» / автообработка
│                              │
▼                              ▼
runProcessing($force)         fetch('api.php?action=run')
│                              │
│  1. runSftpSync($force) ──────┘  (если sftp.enabled)
│     SftpSync → cURL+SFTP → листинг → скачать → переместить в Processed на SFTP
│     XML-файлы в input/moyagent/
│
│  2. runPullSync($force)            (если smarttravel.enabled && mode=pull)
│     PullSync → cURL+BasicAuth+Proxy → SmartTravel API → JSON в input/smarttravel/
│
│  2.5. syncReferences()              (если references.auto_sync && api_url не пуст)
│       ReferenceManager→syncAll() → обновление references/*.json
│
│  3. Processor->run($force)
└──────────┬───────────────────┘
▼
┌─────────────────┐
│  ParserManager  │  auto-discovery parsers/.php
└───────┬─────────┘
▼
┌─────────────────┐
│   Processor     │  glob(*.xml + *.json) → parse → saveJson → send → move
└───────┬─────────┘
│
┌───────┼────────────┬───────────┐
▼       ▼            ▼           ▼
MoyAgent  SmartTravel  DemoHotel  Новый
Parser    Parser       Parser     Parser
│       │            │
└───────┼────────────┘
▼
Массив ORDER (PHP array)
│
┌───────┼────────┐
▼                ▼
json/*.json      ApiSender→1С
│                ├── json_api/*.json (prepareForApi(), то же имя файла)
│                └── api_send.log



### 4.2. Потоки данных Web UI
index.php ─── assets/app.js ─── assets/style.css
│  fetch('api.php?action=logs')        → app.log
│  fetch('api.php?action=run')         → process.php
│  fetch('api.php?action=settings')    → settings.json
│  fetch('api.php?action=clear_logs')  → app.log

data.php ─── серверный рендеринг + JS ─── style.css
│  fetch('api.php?action=resend')       → повторная отправка (source=json — из json/, source=api — из json_api/)
│  fetch('api.php?action=clear_json')   → удаление всех JSON из json/ и json_api/
│  fetch('api.php?action=api_json')     → payload для 1С в окне «JSON для 1С» (клик по имени файла)
│  fetch('api.php?action=save_api_json')→ сохранение отредактированного payload в json_api/

api_logs.php ─── встроенный JS ─── style.css
│  AJAX к самому себе (?action=get_logs/clear_logs/get_settings)

sftp_sync.php ─── standalone (CLI + браузер) ─── для ручного/отдельного запуска
│  SFTP также встроен в runProcessing() — вызывается при каждом «Запустить» и автообработке



### 4.3. Ключевые архитектурные решения

1. **Auto-discovery парсеров:** `ParserManager` сканирует `parsers/*.php`, сравнивает `get_declared_classes()` до/после, проверяет `implementsInterface('ParserInterface')`
2. **Файловое хранилище:** JSON, XML, текстовые логи — без СУБД
3. **Двойная точка входа:** `process.php` — CLI (cron) и модуль (require из api.php)
4. **Пять раздельных логов:** `app.log`, `api_send.log` (JSON Lines), `sftp_sync.log`, `pull_sync.log`, `webhook.log`
5. **Интервальный контроль:** cron проверяет `last_run + interval`, UI — `force=true`
6. **SFTP через cURL:** используется встроенная поддержка SFTP в ext-curl (libssh2), без ext-ssh2 и без внешних библиотек
7. **SFTP встроен в runProcessing:** при каждом запуске (Web UI или CLI) сначала runSftpSync(), затем Processor. sftp_sync.php остаётся для standalone-запуска
8. **SmartTravel PUSH+PULL:** один парсер, два режима. PUSH: webhook.php (POST → input/smarttravel/ → Processor). PULL: PullSync (GET + Basic Auth + HTTP-прокси → input/smarttravel/). Переключение — поле `mode` в settings.json

### 4.4. Processor.run() — детальная логика
Проверка интервала: if (!$force && !isIntervalPassed()) → return
Получение папок: $folders = ParserManager->getRegisteredFolders()
Сначала glob("input/$folder/*.xml + *.json") по всем поставщикам
Если файлов нет — 1С не опрашивается, цикл завершается
Если файлы есть: $apiAvailable = ApiSender->isAvailable() (HEAD, 2с), затем цикл по файлам:
try:
result = $parser->parse(xmlFile)
refResult = ReferenceManager->enrich(result, $folder, $fileName)
result = refResult['order']
refResult['warnings'] → WARNING в app.log (в Error/ НЕ переводит)
saveJson($result, $folder, $xmlFile)
writeApiPayload(…) → json_api/ (всегда)
SendPolicy->checkOrder($folder, $order):
  тип услуги выключен → logSkipped() (SKIP в api_send.log), отправки нет
  иначе if ($apiAvailable): ApiSender->send(…) — ВСЕГДА, даже без UID
moveFile($xmlFile, "Processed/")
catch:
moveFile($xmlFile, "Error/")
Logger->error(…)
updateLastRunTime() → settings.json.last_run = time()



### 4.5. Logger

- Формат: `[Y-m-d H:i:s] [LEVEL] message`
- Уровни: INFO, WARNING, ERROR, SUCCESS
- Ротация: >5 МБ → `app.log.old` (1 архив)
- Запись: `FILE_APPEND | LOCK_EX`
- Чтение: `getLinesChunk(offsetFromEnd, limit)` — чанк с конца (журнал на index.php); `getFilteredLinesChunk($needles, offsetFromEnd, limit, maxScanLines)` — то же, но только строки с одной из подстрок (журнал настроек на setup.php). Глубина просмотра ограничена `maxScanLines`: события настроек редкие, без предела каждый опрос перечитывал бы весь лог

---

## 5. Формат ORDER / RSTLS

### 5.1. Структура ORDER

```json
{
  "UID": "8fd8578c-c002-4e73-891d-278373b59ef4",
  "INVOICE_NUMBER": "125359005865",
  "INVOICE_DATA": "20260226155022",
  "CLIENT": null,
  "SOURCE_FILE": "125359005865.xml",
  "PARSED_AT": "2026-03-03 12:19:06",
  "PRODUCTS": [
    {
      "UID": "a1b2c3d4-...",
      "PRODUCT_TYPE": { "NAME": "Авиабилет", "CODE": "000000001" },
      "NUMBER": "6076506222015",
      "ISSUE_DATE": "20260226152252",
      "RESERVATION_NUMBER": "G1ZXKP",
      "BOOKING_AGENT": { "CODE": "022", "NAME": "Валерия Подунай" },
      "AGENT": { "CODE": "022", "NAME": "Валерия Подунай" },
      "STATUS": "продажа",
      "TICKET_TYPE": "OWN",
      "PASSENGER_AGE": "ADULT",
      "CONJ_COUNT": 2,
      "PENALTY": 0,
      "CARRIER": { "UID": "...", "CODE": "EY", "NAME": "Этихад Эйрвэйз" },
      "SUPPLIER": { "UID": "...", "CODE": "moyagent", "NAME": "Мой Агент ООО" },
      "COUPONS": [
        {
          "FLIGHT_NUMBER": "842",
          "FARE_BASIS": "DKN0AC2R",
          "DEPARTURE_AIRPORT": { "UID": "...", "CODE": "SVO", "NAME": "Шереметьево" },
          "DEPARTURE_DATE": "20260405",
          "DEPARTURE_TIME": "124000",
          "ARRIVAL_AIRPORT": { "UID": "...", "CODE": "AUH", "NAME": "Абу-Даби" },
          "ARRIVAL_DATE": "20260405",
          "ARRIVAL_TIME": "191000",
          "CLASS": "D",
          "AIRLINE": { "UID": "...", "CODE": "EY", "NAME": "Etihad Airways" },
          "SERVICE_CLASS": { "UID": "...", "CODE": "D", "NAME": "Бизнес" }
        }
      ],
  "TRAVELLER": "MAKAROV KONSTANTIN",
      "TAXES": [
        { "CODE": "", "AMOUNT": 787970, "EQUIVALENT_AMOUNT": 787970, "VAT_RATE": 0, "VAT_AMOUNT": 0 },
        { "CODE": "RI", "AMOUNT": 3182, "EQUIVALENT_AMOUNT": 3182, "VAT_RATE": 0, "VAT_AMOUNT": 0 }
      ],
      "CURRENCY": { "UID": "...", "CODE": "RUB", "NAME": "Российский рубль" },
      "PAYMENTS": [
        { "TYPE": "INVOICE", "AMOUNT": 834132, "EQUIVALENT_AMOUNT": 834132, "RELATED_TICKET_NUMBER": null }
      ],
      "COMMISSIONS": [],
      "REFUND": { "только для возвратов" }
    }
  ]
}
5.2. Обязательные поля
Уровень	Поле	Тип	Описание
Корень	UID	UUID v4	Уникальный ID заказа
Корень	INVOICE_NUMBER	string	Номер заказа
Корень	INVOICE_DATA	YYYYMMDDHHmmss	Дата заказа
Корень	CLIENT	null	Всегда null: контрагент определяется на стороне 1С (ТЗ допускает null), код клиента из файла поставщика отбрасывается
Корень	PRODUCTS	array	Массив продуктов (≥1)
Product	UID	UUID v4	Уникальный ID продукта
Product	PRODUCT_TYPE	{NAME, CODE}	Тип продукта
Product	NUMBER	string	Номер билета (as-is из XML; в POST в 1С код авиакомпании срезается)
Product	STATUS	string	продажа / возврат / обмен
Product	TRAVELLER	string	ФАМИЛИЯ ИМЯ
Product	SUPPLIER	{UID,CODE,NAME}	После enrich() — объект с UID из справочника suppliers
Product	CARRIER	{UID,CODE,NAME}	После enrich() — объект с UID из справочника airlines (до enrich — строка IATA)
Product	RESERVATION_NUMBER	string	PNR (rloc) и номер заказа: `{rloc} - {ord_id}` (MoyAgent)
Product	BOOKING_AGENT	{CODE,NAME}	ФИО из reservation[@bookingAgent]; после enrich() CODE — код агента из agents.json, NAME — ФИО из заказа. UID нет. Не найден → 999 / «Агент не найден»
Product	AGENT	{CODE,NAME}	ФИО из air_ticket_doc[@issuingAgent]; после enrich() CODE — код агента из agents.json, NAME — ФИО из заказа. UID нет. Не найден → 999 / «Агент не найден»
Product	TAXES	array	Первый (CODE="") = тариф
Product	PAYMENTS	array	Платежи
5.3. Служебные поля (удаляются перед отправкой в 1С)
SOURCE_FILE, PARSED_AT

5.4. Блок REFUND (только возвраты)
json

"REFUND": {
  "DATA": "20251115120000",
  "AMOUNT": 14500.00,
  "EQUIVALENT_AMOUNT": 14500.00,
  "FEE_CLIENT": 0,
  "FEE_VENDOR": 0,
  "PENALTY_CLIENT": 3000.00,
  "PENALTY_VENDOR": 3000.00
}
5.5. Коды типов продуктов
CODE	NAME
000000001	Авиабилет / ЖД-билет
000000003	Отельный билет
6. Парсеры
6.0. ParserInterface — контракт
Метод	Возвращает	Описание
getSupplierFolder()	string	Имя папки в input/
getSupplierName()	string	Название поставщика
parse($xmlFilePath)	array	Массив ORDER. При ошибке — Exception
Создание нового парсера: создать parsers/XxxParser.php implements ParserInterface + input/folder/ — auto-discovery подхватит.

6.1. MoyAgentParser V5 — «Мой агент» (авиабилеты)
Файл: parsers/MoyAgentParser.php
Папка: input/moyagent/
Формат XML: <order_snapshot>
Операции: TKT, REF, RFND, CANX
Маппинг полей XML → JSON (V5):

JSON-поле	Источник в XML
SUPPLIER	getSupplierName() → "Мой агент"
RESERVATION_NUMBER	`{rloc} - {ord_id}` через buildReservationNumber(); INVOICE_NUMBER = ord_id отдельно
BOOKING_AGENT	reservation[@bookingAgent]
AGENT	air_ticket_doc[@issuingAgent]
CARRIER	air_ticket_prod[@validating_carrier]
NUMBER	air_ticket_doc[@tkt_number] (as-is)
TRAVELLER	passenger[@name] + [@first_name] + [@middle_name?]
Конъюнкции (V4+):

XML-структура: один билет = несколько air_ticket_prod:


prod_id=0: supplier="607", fare=787970, 2 сегмента (основной)
prod_id=1: supplier="BSP_RU1", fare=0, 1 сегмент (конъюнкция)
emd_ticket_doc prod_id="1" main_prod_id="0" ← связь!
Алгоритм:

buildConjLinksMap() → карта child_prod_id → main_prod_id
Child-продукты пропускаются, присоединяются к main-группе
buildCouponsFromGroup() / buildTaxesFromGroup() с дедупликацией
Финансы из main-продукта (maxFare)
Все методы:

Метод	Версия	Описание
parse()	V1	Главный метод парсинга
buildPassengersMap()	V1	Карта psgr_id → данные (+ middle_name, doc_type, doc_number, doc_country, doc_expire)
buildTravelDocsMap()	V5	Карта prod_id → данные (+ issuingAgent, flight_type_raw)
buildReservationsMap()	V5	Карта supplier → данные (+ bookingAgent)
buildConjLinksMap()	V4	Карта child_prod_id → main_prod_id
getMainReservation()	V5	Первая reservation из XML
findRelatedProdIds()	V4	Все связанные prod_id (для возвратов)
buildCouponsFromGroup()	V4	Купоны из группы с дедупликацией
buildTaxesFromGroup()	V4	Таксы из группы с дедупликацией
sumEmdTaxes()	V6	Сумма такс air_tax[@code=EMD] одного air_ticket_prod
splitEmdTaxLines()	V6	Делит готовый массив TAXES на строки EMD и остальные (сумма считается по тем же строкам, что убираются)
groupHasEmdDoc()	V6	Есть ли у группы реальный emd_ticket_doc — тогда явную таксу не делим
buildImplicitEmdProduct()	V6	EMD-продукт из явной таксы: номер {билет}-emd, EMD_NAME = «EMD», сумма только по таксе
buildCommissions()	V1	service_fee + fees/fee[@type=commission]
buildPaymentsFromXml()	V5	INVOICE = fare+taxes продукта; сумма заказа из XML не копируется (там уже есть service_fee, он уходит в COMMISSIONS)
extractPenalty()	V1	Сумма air_tax[@code=PEN]
analyzeOrderType()	V1	Определяет TKT/REF/RFND/CANX
formatDateTime()	V1	"2025-10-13 12:16:00" → "20251013121600"
mapPassengerAge()	V6	Типы пассажиров через MoyAgentConstants (adt, chd, inf, src, yth, ins)
mapDocType()	V6	IATA-код типа документа → название (MoyAgentConstants)
mapGender()	V6	M, F, MI, FI → мужчина, женщина и т.д. (MoyAgentConstants)
mapCabinClass()	V6	E,B,F,W,A → ECONOMY, BUSINESS, FIRST и т.д.
mapTypeId()	V6	1–6 → Эконом, Бизнес, Первый и т.д.
mapFlightType()	V6	regular, charter, lowcost и т.д. → русские названия
mapGdsId()	V6	crs (число) → название GDS
mapSegmentStatus()	V6	Код статуса сегмента → название
buildPassengerDocInfo()	V6	Извлечение полей документа пассажира (birth_date, gender, doc_type, doc_number, middle_name, doc_country, doc_expire)
mapTicketStatus()	V1	TKT→продажа, REF→возврат

Конъюнкции V6: скрытые конъюнкции
Проблема: Некоторые заказы «Мой агент» содержат конъюнкционные бланки, которые не связаны через emd_ticket_doc[@main_prod_id]. Вместо этого они оформлены как обычные air_ticket_prod + air_ticket_doc с операцией TKT.

Признаки скрытой конъюнкции:

fare="0", taxes="0"
Нет дочерних <air_seg> (0 сегментов)
Тот же psgr_id что у основного продукта
tkt_number отличается на 1–9 от основного
Примеры:


Заказ 125359082621: prod_id=0 (tkt=...777, fare=45595, 4 сегмента)
                    prod_id=2 (tkt=...778, fare=0, 0 сегментов) ← скрытая конъюнкция

Заказ 125359052102: prod_id=0 (tkt=...454, fare=30125, 4 сегмента)
                    prod_id=2 (tkt=...455, fare=0, 0 сегментов) ← скрытая конъюнкция
Алгоритм определения (этап 2 в buildConjLinksMap):

Для каждого air_ticket_prod с fare=0 и seg_count=0
Если не привязан через этап 1 (emd_ticket_doc)
Ищем кандидата: тот же psgr_id, fare > 0, есть сегменты, tkt_number ± 1..9
Выбираем ближайший по номеру билета
Нюанс PHP: числовые строковые ключи массива автоматически конвертируются в integer ("0" → 0). При сравнении используется явное (string) приведение.

Тест: 125359052102.xml — тест-кейс 6 в test.php

EMD из явной таксы (без emd_ticket_doc)
Проблема: у части заказов («Мой агент», перевозчики XZ, PC, W9, EW, V7, VY) EMD приходит не бланком, а таксой внутри авиабилета:


<air_ticket_prod prod_id="0" fare="20490.6" taxes="5043.84">
  <air_seg ...><air_tax code="EMD" amount="5043.84"/></air_seg>
</air_ticket_prod>
Своего номера бланка у такой услуги нет, `emd_ticket_doc` отсутствует, поэтому раньше заказ уходил в 1С одной продажей на тариф + таксу, а графы «EMD УСЛУГА» и «ОСН.Билет» оставались пустыми.

Алгоритм (buildImplicitEmdProduct):
- такса EMD вычитается из суммы авиабилета и убирается из его TAXES (остальные таксы, например `ALL` у PC, остаются на билете);
- Если у EMD нет своего номера или он совпадает с номером билета (после normalizeTicketNumber), отдельный продукт не создаётся: сумма и `EMD_NAME` остаются на билете. В таблице одна строка, в 1С один продукт. Старые json с парой «билет + {билет}-emd» схлопывает `prepareForApi()` при отправке.
- Если номер бланка EMD другой, он по-прежнему отдельный продукт: `PRODUCT_TYPE` = EMD/000000001, свои `NUMBER` и сумма, `COUPONS` билета (чтобы 1С собрала направление).
- `air_ticket_prod` без `air_ticket_doc` операции TKT — бронь, в заказ не входит. Файл без единой выписки не пишется в json и не уходит в 1С, XML переносится в Processed.
- Пустой `air_seg` без аэропортов не считается сегментом: нулевой бланк с номером ±1…9 склеивается с билетом и не становится неоплаченным билетом.
- `UID` = `productUID(папка, normalizeTicketNumber(билет) . '-emd')` — от нормализованного номера, иначе один и тот же EMD получил бы разные UID в файлах с кодом АК и без;
- при возврате EMD возвращается своим продуктом с тем же UID: `REFUND.AMOUNT` = такса EMD возвратного `air_ticket_prod`, штраф остаётся на билете;
- `ApiSender::stripTicketPrefix()` сохраняет суффикс `-emd`, поэтому у 13-значных номеров (PC) билет и EMD уходят в 1С в одном формате: `2263660885` и `2263660885-emd`.

Условия применения (иначе поведение прежнее): такса EMD > 0, номер билета непустой, у группы нет реального `emd_ticket_doc`, сумма таксы EMD не больше атрибута `taxes` — последнее страхует от отрицательной суммы билета.

Тесты: 1253510791958.xml (XZ), 1253510791896.xml (PC, EMD + ALL), 1253510693429.xml (возврат) — тест-кейсы 7–9 в test.php

6.2. SmartTravelParser — SmartTravel (ЖД-билеты)
Файл: parsers/SmartTravelParser.php
Папка: input/smarttravel/
Формат: JSON (PUSH и PULL)
Один файл, два режима:
- PUSH (webhook): JSON с ключом "OrderItem" → parsePushReport() → один ORDER
- PULL (API): JSON с ключом "Orders" → parsePullResponse() → массив ORDER-ов
Маппинг:
- INVOICE_NUMBER = OrderId
- INVOICE_DATA = CreateDateTime → YYYYMMDDHHmmss
- CLIENT = PosSysName
- PRODUCTS[].NUMBER = BlankNumber
- PRODUCTS[].STATUS = OperationType → Purchase="продажа", Return="возврат"
- PRODUCTS[].TRAVELLER = LastName + FirstName (верхний регистр)
- PRODUCTS[].CARRIER = CarrierDescription
- TAXES: если в бланке `ServicePrice` или `AdditionalPrice` больше нуля — «Тариф» (`BaseFare`, иначе сумма минус сервис) и `SERVICE` (`ServicePrice` + `AdditionalPrice`, НДС 20% внутри строки, отдельной строки VAT нет). Иначе по-прежнему вся сумма бланка одной строкой тарифа и `VAT`, если НДС есть
- COMMISSIONS = ClientFeeCalculation.Charge (CLIENT) + AgentFeeCalculation.Charge (VENDOR)
- COUPONS = маршрут (OriginLocationName → DestinationLocationName)
- Данные пассажира: BirthDate, Sex, DocumentType, DocumentNumber, MiddleName, CitizenshipCode
- PRODUCT_TYPE: {NAME: "ЖД-билет", CODE: "000000001"}
Зависимости: SmartTravelConstants.php (маппинги Sex, DocumentType, OperationType, CarType и т.д.)
Транслитерация: таблицы в SmartTravelConstants, метод transliterate() доступен, но не применяется по умолчанию.
Тест: smarttravel_push_railway.json — ЖД покупка, 1 бланк, Москва→С-Петербург

6.3. DemoHotelParser — шаблон
Файл: parsers/DemoHotelParser.php (202 строки)
Папка: input/demo_hotel/
Формат XML: <hotel_order>
Служит шаблоном для новых парсеров
7. API Sender — отправка в 1С
7.1. Параметры
json

{
  "api": {
    "enabled": true,
    "url": "http://10.30.88.24/TRADE/hs/CRM_Exchange/Order",
    "login": "api_user",
    "password": "api_password",
    "timeout": 5
  }
}
7.2. Формат отправки
Метод: POST, Auth: Basic Auth
Заголовки: Content-Type: application/json; charset=utf-8, Accept: application/json
Тело: JSON ORDER после prepareForApi():
- удаляются SOURCE_FILE, PARSED_AT
- SUPPLIER, CARRIER, CURRENCY, DEPARTURE_AIRPORT, ARRIVAL_AIRPORT → плоский UID (строка), не объект {UID,CODE,NAME}
- CLIENT — null (пустое значение тоже превращается в null, ТЗ его допускает)
- NUMBER / RELATED_TICKET_NUMBER (продукт и PAYMENTS) — 13-значный номер режется до 10: «5552379660766» → «2379660766» (ЖД-бланки из 14 цифр не трогаются); суффикс `-emd` сохраняется: «6242263660885-emd» → «2263660885-emd»
- TAXES: такса с пустым CODE (тариф) получает CODE = «Тариф» (ApiSender::FARE_TAX_CODE)
- у AGENT/BOOKING_AGENT снимается UID (в 1С его нет)
- купоны: собираются DEPARTURE_DATETIME / ARRIVAL_DATETIME из DATE+TIME; убираются DATE/TIME, AIRLINE, SERVICE_CLASS, CLASS_NAME, TYPE_ID*, SEGMENT_STATUS*
В файлах json/ полный ORDER с объектами сохраняется — для data.php.
Результат prepareForApi() дополнительно пишется в json_api/ под тем же именем файла
(ApiSender::writeApiPayload(), вызывается из Processor даже при выключенном API) — чтобы
в браузере было видно и можно было править ровно то, что уходит в 1С. prepareForApi()
идемпотентен: повторный прогон готового payload ничего не меняет, поэтому
отредактированный json_api/ отправляется как есть (resend с source=api).
Профиль UID: references.uid_profile = "prod"|"test" — при test подставляется uid_test из справочника (если задан). В репозитории стоит test; рядом лежит ключ-подсказка _uid_profile_hint.
SSL: верификация отключена
7.3. Проверка доступности
isAvailable() — HEAD-запрос, timeout 2с. Вызывается только если во входных папках найдены файлы (или webhook разобрал заказ). Пустой цикл проверки файлов в 1С не ходит. Результат кешируется на весь цикл.

7.4. Логирование
Каждая отправка → строка в logs/api_send.log (JSON Lines):

json

{"timestamp":"2026-02-26 13:30:00","file":"order.json","source_xml":"order.xml","status":"success","http_code":200,"response":"OK","duration":0.45}
7.5. Повторная отправка (resend)
api.php?action=resend (POST, {file, source}) → читает JSON и отправляет через ApiSender.
- source отсутствует или "json" (кнопка 🔄 в таблице): берётся заказ из json/, payload собирается
  заново, копия в json_api/ обновляется.
- source = "api" (кнопка «Сохранить и отправить в 1С» в окне «JSON для 1С»): отправляется
  json_api/<file> как есть, без перезаписи.

7.6. Окно «JSON для 1С» (data.php)
Клик по имени файла в таблице открывает модальное окно с payload из json_api/.
- api.php?action=api_json (GET, file) — отдаёт json_api/<file>; если файла нет (заказ обработан
  до появления папки), payload собирается на месте из json/<file> и сохраняется.
- api.php?action=save_api_json (POST, {file, content}) — проверяет JSON через json_decode
  (ошибка → HTTP 400 с json_last_error_msg()), пишет нормализованный вариант в json_api/.
Правка в этом окне меняет только payload; таблица строится по json/ и не меняется.

7.7. Галки отправки по поставщикам (SendPolicy)
Настраиваются на странице setup.php, пишутся в config/settings.local.json (overlay; git pull не затирает):

json

"setup": {
  "password": "95123",
  "suppliers": {
    "moyagent": { "xml_enabled": true, "enabled": true, "sale": true, "refund": false, "exchange": true }
  }
}
Три независимых блока на setup.php:
- `xml_enabled` — обработка XML/JSON из папки input/{поставщик}/. Выключено: файлы остаются в папке
- `enabled` — обмен через API (SFTP, PULL, входящий webhook). Выключено: внешних запросов нет
- `sale` / `refund` / `exchange` — отправка этого типа услуги в 1С. Типы соответствуют PRODUCTS[].STATUS: sale = «продажа», refund = «возврат», exchange = «обмен»
Логика (core/SendPolicy.php):
- Поставщика нет в настройках (новый парсер) или ключа нет → галка включена
- Неизвестный STATUS → отправка разрешена (лучше отправить, чем потерять)
- Заказ уходит в 1С одним документом, поэтому выключенный тип хотя бы у одного продукта блокирует весь заказ
- Галки типов услуг блокируют только HTTP-отправку: parse, json/, json_api/ и перенос в Processed/ работают, если обработка XML включена
- Пропуск пишется в logs/api_send.log со статусом SKIP (ApiSender::logSkipped) и строкой INFO в app.log
Точки применения: Processor::run() и processSingleFile() смотрят xml_enabled; process.php / sftp_sync.php / webhook.php / диагностика смотрят enabled; checkOrder() и api.php?action=resend смотрят sale/refund/exchange.
Для resend папка поставщика берётся из имени JSON-файла ({папка}_{имя}_{Ymd_His}.json, SendPolicy::detectFolder, совпадение по самому длинному префиксу); имя не распознано → отправка разрешается.

8. SFTP-синхронизатор
8.1. Назначение
Автоматическое копирование XML-файлов с SFTP-сервера поставщика («Мой агент») в локальную папку input/moyagent/ для дальнейшей обработки парсером.

8.2. Архитектура
core/SftpSync.php (~280 строк) — класс SFTP-клиента на основе cURL
sftp_sync.php (~110 строк) — автономная точка входа (CLI + браузер)
Транспорт: cURL + протокол SFTP (libssh2), без ext-ssh2, без внешних библиотек
Аутентификация: по паролю (CURLSSH_AUTH_PASSWORD)
Проверка host key: отключена (внутренняя сеть, CURLOPT_SSH_KNOWNHOSTS → /dev/null)
8.3. Настройки (секция sftp в settings.json)
json

{
  "sftp": {
    "enabled": true,
    "host": "10.4.175.11",
    "port": 22,
    "login": "myagent",
    "password": "Kur123",
    "remote_path": "ma-files",
    "local_path": "input/moyagent",
    "interval": 60
  }
}
Параметр	Тип	Описание
enabled	bool	Включить/выключить синхронизацию
host	string	IP-адрес SFTP-сервера
port	int	Порт SSH (по умолчанию 22)
login	string	Имя пользователя SFTP
password	string	Пароль SFTP
remote_path	string	Папка на SFTP (относительный путь от ~/)
local_path	string	Локальная папка (относительный или абсолютный путь)
interval	int	Интервал между синхронизациями (секунды)
8.4. Логика синхронизации

1. Проверить интервал (sftp_last_run.txt + interval)
2. Прочитать настройки из settings.json → секция sftp
3. Подключиться к SFTP (testConnection)
4. Получить список *.xml файлов (listRemoteXmlFiles)
5. Для каждого файла:
   a. Скачать в local_path/ (downloadFile)
   b. Проверить: файл существует, размер > 0
   c. Переместить на SFTP в remote_path/Processed/ (moveToProcessed)
6. Обновить sftp_last_run.txt
7. Записать в logs/sftp_sync.log
8.5. Методы SftpSync
Метод	Описание
__construct($config, $logFile)	Настройка подключения, формирование baseUrl
sync()	Основной метод: листинг → скачать → переместить
testConnection()	HEAD-запрос к SFTP для проверки связи
listRemoteXmlFiles()	CURLOPT_DIRLISTONLY, фильтр *.xml
downloadFile($remote, $local)	CURLOPT_FILE → fwrite в локальный файл
moveToProcessed($fileName)	CURLOPT_QUOTE → rename на SFTP
buildRemoteUrl($suffix)	Формирование sftp://user@host:port/~/path/
createCurlHandle($url)	Общие настройки cURL: auth, known_hosts, SSH_AUTH_TYPES
8.6. Перемещение файлов (двухуровневое)

SFTP-сервер                          Сервер парсера
ma-files/                            input/moyagent/
├── order123.xml ──── скачать ────→  ├── order123.xml
│                                    │
├── Processed/                       ├── Processed/
│   └── order123.xml ← переместить   │   └── order123.xml ← после парсинга
│       (SftpSync)                   │       (Processor)
│                                    │
                                     ├── Error/
                                     │   └── bad.xml ← если ошибка парсинга
                                     │       (Processor)
На SFTP: SftpSync перемещает скачанный файл в ma-files/Processed/
Локально: Processor перемещает обработанный файл в input/moyagent/Processed/ (успех) или input/moyagent/Error/ (ошибка) — без изменений
8.7. Запуск
**Встроенный pipeline (без cron):** кнопка «Запустить» и автообработка в index.php вызывают api.php?action=run → runSftpSync + runProcessing (SFTP + обработка в одном запросе).

bash

# CLI (cron) — один скрипт: SFTP + обработка
* * * * * php /path/to/parser_v5/process.php

# Standalone SFTP (если нужен отдельный запуск)
* * * * * php /path/to/parser_v5/sftp_sync.php
http://server/parser_v5/sftp_sync.php?force=1
php sftp_sync.php --force
8.8. Логирование
Отдельный файл logs/sftp_sync.log, формат как app.log:


[2026-03-10 14:07:26] [INFO] Начало синхронизации SFTP
[2026-03-10 14:07:26] [INFO] Сервер: 10.4.175.11, папка: ma-files
[2026-03-10 14:07:27] [INFO] Соединение с SFTP установлено
[2026-03-10 14:07:27] [INFO] Найдено файлов на SFTP: 3
[2026-03-10 14:07:28] [SUCCESS] Скачан: order123.xml (45.2 KB)
[2026-03-10 14:07:28] [INFO] Перемещён на SFTP в Processed/: order123.xml
[2026-03-10 14:07:29] [INFO] Синхронизация завершена. Скачано: 3, ошибок: 0
Ротация: >5 МБ → sftp_sync.log.old

8.9. Текущий статус
✅ Код реализован и протестирован (подключение работает)
⚠️ Сетевой доступ не открыт: сервер парсера (127.0.0.1) не может достучаться до SFTP-сервера (10.4.175.11) — все порты timeout
⏳ Требуется: администратор сети должен открыть доступ с сервера парсера к 10.4.175.11:22
8.10. Справочники и импорт из 1С
Назначение: подстановка UID из 1С в JSON ORDER (ReferenceManager::enrich()).

Три способа заполнения references/*.json:
1. **Импорт из выгрузки 1С** (основной, гибрид) — на setup.php: выбрать несколько .txt с диска **или** кнопку «Из папки на сервере» (файлы уже в references/import/, для крупных вроде Контрагенты.txt). POST api.php?action=import_references (сессия Setup) → при upload сохраняет в import/ → ReferenceImporter::importAll(); при успехе *.txt удаляются, пишется references.last_import
2. Вручную — правка references/*.json
3. Через API 1С — syncReferences() при references.auto_sync=true (api_url пока пуст)

Соответствие выгрузок и справочников (ReferenceImporter::getImportMap()):

Файл выгрузки	Справочник	uid	code	name
Валюты.txt	currencies.json	UID	trim(Наименование): RUB, TL	НаименованиеПолное
АвиаКомпании.txt	airlines.json	UID	КодБуквенный: LH, SU	Наименование
АэропортыСтанцииЖД.txt	airports.json	UID	код из КодМОМ: ZRH	Наименование
Агенты.txt / Пользователи.txt	agents.json	— (нет в 1С)	КодМОМ: 022	ФизическоеЛицо
Города.txt	cities.json	UID	КодМОМ (PLD, 1552997), иначе Код	Наименование
Страны.txt	countries.json	UID	КодАльфа2 (RU), иначе КодАльфа3 (RUS)	Наименование
Контрагенты.txt	suppliers.json / clients.json	UID	code = folder парсера / rstls	Наименование

Нюансы выгрузки:
- КодМОМ у аэропортов встречается в трёх формах: "airport ZRH", " ZIA" и "LOS" — берётся последнее слово после trim
- ЖД-вокзалы (Тип=ЖДВокзал) тоже импортируются, у них КодМОМ — числовой код станции (2024713)
- Записи без кода и дубликаты по коду пропускаются (в лог — количество)
- Рубль в 1С называется «руб.», парсер отдаёт RUB — соответствие через поле aliases
- У большинства стран «Код» равен «--» (устаревшие дубли наименований) — записи без КодАльфа2/КодАльфа3 пропускаются

Контрагенты (ReferenceImporter::importContractorRefs()):
Контрагенты.txt весит ~24 МБ (около 740 тыс. строк), целиком в справочник он не переносится.
Файл читается потоково (streamJsonRows: чанки по 256 КБ, границы объектов по балансу фигурных скобок),
и из него выбираются только контрагенты из белого списка getContractorRefMap():

code	Наименование в 1С	UID	куда
moyagent	Мой Агент ООО (с висячим пробелом)	44ad7ae0-2244-11ef-9246-0050569c2148	suppliers.json
smarttravel	РЖД - ЦИФРОВЫЕ ПАССАЖИРСКИЕ РЕШЕНИЯ	9f86f6c1-9b69-11e9-b97d-0050569c2148	suppliers.json
rstls	РС ТЛС ООО	63a8bcb0-9b69-11e9-b97d-0050569c2148	clients.json

Импорт мержит, а не перезаписывает: записи с кодами вне белого списка сохраняются,
а у ручных записей с заполненным name и пустым uid UID дозаполняется из выгрузки.
Первый элемент suppliers.json / clients.json — запись-подсказка (_hint, _source, _template)
без поля code; findByCode() такие записи игнорирует, удалять подсказку не нужно.
Наименования сверяются только по полю «Наименование» после нормализации (регистр, ё→е,
знаки препинания и лишние пробелы). «НаименованиеПолное» не используется: у постороннего
контрагента «РСТЛС НАПИТКИ» там записано ООО "РС ТЛС".

Поле aliases: дополнительные написания кода/имени, по которым тоже идёт поиск.
Используется для валют («руб.» ↔ RUB) и агентов (латиница «Elizaveta Perekrestova»).

Поиск агентов (ReferenceManager::findAgentByName()): в 1С нет UID, а ФИО записано полностью
(«Перекрестова Елизавета Евгеньевна»), в заказе — коротко («Елизавета Перекрестова»).
Поэтому: сначала точное совпадение (по name и aliases, с нормализацией),
затем — вхождение всех слов заказа в ФИО из 1С. Несколько кандидатов → WARNING, подстановки нет.

Незаполненные справочники НЕ переводят файл в Error/ — обработка считается успешной.
service_classes вообще не ищется по справочнику: SERVICE_CLASS собирается как
{UID:"", CODE:код, NAME:код} (в 1С поле не уходит, prepareForApi() его снимает), поэтому
WARNING'ов по классам обслуживания в app.log больше нет.

Что подставляет enrich() (ReferenceManager):
- CLIENT (корень заказа) — null (ТЗ допускает), контрагент проставляет 1С.
  Код клиента из файла поставщика (MA1PA6 у «Мой агент», PosSysName у SmartTravel) в 1С не уходит.
- SUPPLIER — {UID, CODE, NAME} из suppliers.json по folder парсера
- CARRIER — {UID, CODE, NAME} из airlines.json (парсеры отдают строку IATA)
- AGENT / BOOKING_AGENT — в json/ после enrich() оба {CODE, NAME} (не найден → 999 «Агент не найден»); в payload 1С (prepareForApi / json_api/) AGENT всегда null, BOOKING_AGENT остаётся {CODE, NAME}
- CURRENCY, DEPARTURE_AIRPORT / ARRIVAL_AIRPORT, AIRLINE, SERVICE_CLASS
- cities и countries только импортируются: полей CITY/COUNTRY в ORDER нет

9. Web UI
9.1. index.php — Панель управления
Три журнала сверху вниз (polling 3с, независимая прокрутка и подгрузка истории):
1. Обработка файлов — события по файлам, настройки, API и пр.
2. История запусков — только «Обработка завершена: обработано…» (баннер старта не пишется)
3. Служебные — парсеры, «нет новых файлов», справочники
История в logs/app.log; api.php?action=logs&channel=files|runs|service
Кнопка «Запустить обработку»
Тумблер автообработки
В шапке справа квадратная шестерёнка ⚙ — ссылка на setup.php
В строке статуса справа — дата последнего импорта справочников
Настройки API (url, login, password, timeout, enabled)
JS: assets/app.js
9.2. data.php — Обработанные заказы
Клиентский рендер строк из api.php?action=data_rows, 71 колонка (индексы 0…70)
Кнопка 🔄 для повторной отправки; после resend иконка статуса 1С обновляется без перезагрузки
Колонка «1С» (data-col-index=1): ✓ зелёная (OK), ✗ красная (ERROR), – серая (SKIP), пусто если нет финальной записи; title = message/http_code из api_send.log
Статус подтягивается в data_rows через ApiSender::getLatestStatusByJsonFile() (последний OK/ERROR/SKIP по json_file; SEND игнорируется)
Resizable-столбцы (drag-resize); сохранённый data_column_order сбрасывается, если длина ≠ числу колонок
Фильтр: поле поиска по всем колонкам (клиентская фильтрация)
Сортировка: по дате выписки билета или дате загрузки (↑/↓)
Выгрузка в XLSX: кнопка «Выгрузить в XLSX» — экспорт видимых строк (SheetJS CDN)
formatRstlsDate() — "20251013121600" → "13.10.2025 12:16"
formatAgent() — антидубль (V5): CODE===NAME → одно значение
Даты вылета/прилёта: все сегменты через запятую (V5)
71 колонка (фрагмент начала):

#	Колонка	Источник
0	🔄	UI (resend)
1	1С	api_status из api_send.log
2	#	счётчик
3	Файл	имя JSON
4	Номер заказа	INVOICE_NUMBER
5	Дата заказа	INVOICE_DATA
6	Клиент	CLIENT
7	Тип продукта	PRODUCT_TYPE.NAME
8	EMD услуга	EMD_NAME
9	Осн. билет	RELATED_TICKET_NUMBER
10	Номер билета	NUMBER
11	Дата выписки	ISSUE_DATE
12	Статус	STATUS
13	Пассажир	TRAVELLER
14	Поставщик	SUPPLIER
15	Перевозчик	CARRIER
16	Маршрут	COUPONS[].AIRPORTS
17	Сумма	sum(PAYMENTS[].EQUIVALENT_AMOUNT)
18	Валюта	CURRENCY
19	Исходный файл	SOURCE_FILE
20	Дата загрузки	PARSED_AT
21	UID заказа	UID (8 символов)
22	UID продукта	PRODUCT.UID (8 символов)
23	Номер брони	RESERVATION_NUMBER
24	Выпис. агент	BOOKING_AGENT (formatAgent)
25	Агент	AGENT (formatAgent)
26…70	остальные поля продукта/платежей/возврата/контактов	см. thead в data.php (индексы сдвинуты +1 после вставки колонки «1С»)
9.3. api_logs.php — Логи API
Двухрежимная: HTML-страница + AJAX к самой себе
Читает logs/api_ext.log (внешние обращения: 1С и поставщики) и старые записи api_send.log для истории
Колонки универсальные: дата, отправитель, получатель, система, способ связи, что сделали, результат, код ответа, файл, что произошло, тех. информация, ответ сервера
Галки «Система», «Что сделали» и «Колонки» строятся из ParserManager и журнала, без списка конкретных поставщиков
Галки сохраняются в settings.local.json (`api_logs_peers`, `api_logs_operations`, `api_logs_columns`)
Пояснения обычным языком; тех. колонка — коды, адрес без пароля, HTTP, errno, длительность
Исходящий запрос: отправитель «Парсер», получатель — 1С или поставщик. Ответ и входящие данные — наоборот
HTTP в колонке «Способ связи» подписан «API»
Тестовый запрос и повторная отправка сначала проверяют доступность 1С
Внутренние вызовы api.php (run, settings, опрос журнала) сюда не пишутся
Новый внешний обмен обязан вызвать ExternalLog::write — страница логов не меняется
Не использует app.js — встроенные скрипты
9.3.1. setup.php — Настройки (под паролем)
Вход по паролю из settings.json (setup.password = 95123), сессия PHP ($_SESSION['setup_auth']), ссылка «Выйти из настроек».
Это первый уровень защиты: полноценной авторизации в системе нет, цель — чтобы рядовые сотрудники не меняли настройки.
Содержимое:
- Кнопки «📚 Загрузить справочники» (выбор .txt с диска) и «Из папки на сервере» + дата references.last_import; рядом лимиты PHP upload/post
- Кнопки выгрузки на ПК: «Скачать данные (ZIP)» (refs, текущие settings после слияния base+local, json/json_api, последние 100 input) и «Полный клон (ZIP)» (+весь input + logs). В архиве `config/settings.json` — то, что реально работает на сервере; `settings.local.json` кладётся рядом, если есть. Распаковать в корень parser_v5
- Три отдельных блока из ParserManager: «Обработка XML-файлов из папки», «Обмен через API», «Отправка в 1С» (продажи / возвраты / обмены), кнопка «Сохранить»
- Секция «Диагностика»: кнопка «Проверить» (не при открытии страницы) — доступность API 1С (HEAD), SFTP, SmartTravel PULL и пробная запись в config/, logs/, json/, json_api/, input/moyagent/, input/smarttravel/, references/, references/import/. Заказ в 1С не отправляется. Итог пишется в app.log: `Setup: диагностика — OK: N, FAIL: M, SKIP: K`
- Окно «Журнал настроек»: строки app.log по теме настроек (импорт справочников, сохранение галок, пропуски отправки, предупреждения справочников), опрос раз в 3 с, кнопка «Обновить», подгрузка истории при прокрутке вверх
Каждое изменение галки пишется отдельной строкой: `Setup: «SmartTravel» — «Продажи» - заказы этого типа в 1С не отправляются` (без формулировок «снята/поставлена галка»; сохранение без изменений — «изменений нет»). Такие строки выделены в журнале своим цветом (класс `log-line--setup`, определяется по маркеру `Setup: ` в setup.php и assets/app.js).
Новый парсер появляется на странице автоматически (список от ParserManager), галки по умолчанию включены.
AJAX: api.php?action=setup_get / setup_save / setup_logs / setup_diagnostics / setup_export_data (без сессии — HTTP 403), встроенный скрипт (не app.js).
Журнал вынесен в отдельное действие setup_logs: в блоке setup_get/setup_save создаётся ParserManager, который пишет в app.log «Загружен парсер…», и опрос раз в 3 с засорял бы журнал сам собой.

9.4. test.php — Автотесты
Web + CLI (php_sapi_name() === 'cli')
Тестирует MoyAgentParser (10 XML) и SmartTravelParser (1 JSON)
11 фикстур, 383 assertions
Вспомогательная функция addCheck() — DRY вместо копипаста
PASS-блоки свёрнуты по умолчанию, FAIL — развёрнуты
Badge показывает количество проверок: PASS (22)
Фикстуры и покрытие:

Файл	Описание	Ключевые проверки
125358843227.xml	Продажа, 1 билет, SVO→KZN→SVO	Базовые + даты + CLIENT/VENDOR комиссии
125358829987.xml	Продажа, 3 билета, 3 пассажира	all_travellers, all_tickets
125358832021.xml	Продажа + EMD (2 продукта: авиа + EMD)	2 продукта, даты
125358832769.xml	Возврат REF (2 продукта: авиа + EMD возврат)	REFUND, PENALTY, REFUND.AMOUNT
125359005865.xml	5 авиа + 5 EMD = 10 продуктов, SVO→AUH→SVO	BOOKING_AGENT, AGENT, all_travellers, all_tickets
125358954718.xml	Возврат + 2 EMD (номера и ненулевая сумма), penalty 5060	REFUND, 3 продукта
125359052102.xml	Скрытая конъюнкция (без emd_ticket_doc), VKO→TIV	CONJ_COUNT=2
1253510791958.xml	Продажа с явной таксой EMD (без emd_ticket_doc), FCO→OLB	2 продукта, тариф без EMD, all_tickets с «…-emd»
1253510791896.xml	Продажа PC: такса EMD рядом с ALL, 13-значный номер	на билете тариф + ALL, EMD отдельно
1253510693429.xml	Возврат с явной таксой EMD, FCO→OLB	REFUND.AMOUNT без EMD, EMD-возврат вторым продуктом
smarttravel_push_railway.json	SmartTravel PUSH: ЖД покупка, Москва→С-Петербург	INVOICE_NUMBER=51978, TRAVELLER=ИВАНОВ ИВАН, fare=9481.7
Категории проверок:

Категория	Проверки
Базовые (все файлы)	Парсинг, UID заказа, INVOICE_NUMBER, CLIENT, кол-во продуктов
Первый продукт	Статус, номер билета, пассажир, перевозчик, купоны, валюта, тариф, UID продукта, JSON
V5: маппинг	SUPPLIER, RESERVATION_NUMBER, CONJ_COUNT
V5: агенты	BOOKING_AGENT, AGENT (только 125359005865)
V5: даты	first_dep_dt, first_arr_dt, last_dep_dt, last_arr_dt
V5: комиссии	CLIENT комиссия + сумма, VENDOR комиссия + сумма
Возвраты	REFUND, PENALTY, REFUND.AMOUNT
Multi-passenger	all_travellers, all_tickets
9.5. api.php — AJAX API
action	Метод	Описание
logs	GET	Чанк app.log (offset, limit); с channel=files|runs|service — отфильтрованный чанк канала
run	POST	runSftpSync + runPullSync + runProcessing (SFTP + PULL + обработка, force=true)
settings	GET/POST	Чтение/запись settings.json
clear_logs	POST	Очистка app.log
clear_json	POST	Удаление всех *.json из json/ и json_api/
resend	POST	Повторная отправка JSON в 1С (file, source=json|api)
api_json	GET	Payload для 1С из json_api/ (file); при отсутствии собирается из json/
save_api_json	POST	Сохранение отредактированного payload в json_api/ (file, content)
data_rows	GET	Строки таблицы заказов для data.php
sync_references	POST	Синхронизация справочников через API 1С
import_references	POST	Гибрид: multipart .txt и/или import/ на сервере; сессия Setup; при успехе чистит *.txt и пишет last_import
setup_get	GET	Поставщики (ParserManager) и галки xml_enabled / enabled / sale / refund / exchange; только при сессии setup.php, иначе 403
setup_save	POST	Сохранение галок в settings.local.json → setup.suppliers; в app.log по строке на каждое изменение, в ответе — число изменений; только при сессии setup.php, иначе 403
setup_logs	GET	Журнал настроек: отфильтрованные строки app.log (offset, limit); только при сессии setup.php, иначе 403
setup_diagnostics	GET	Сеть (1С, SFTP, SmartTravel) и пробная запись в рабочие папки; в app.log одна строка с числом OK/FAIL/SKIP; только при сессии setup.php, иначе 403
setup_export_data	GET	ZIP для ПК: mode=data|full; ответ application/zip; сессия setup.php, иначе 403
10. Текущее состояние
Реализовано (✅)
✅ Ядро: Processor, ParserManager, Logger, ParserInterface, Utils
✅ Парсер «Мой агент» V5 — конъюнкции, маппинг полей
✅ Демо-парсер отелей (шаблон)
✅ Отправка в API 1С (HTTP POST, Basic Auth)
✅ Веб-интерфейс (панель, таблица 71 колонка, логи API, тесты)
✅ Повторная отправка (кнопка 🔄), очистка JSON (кнопка «Очистить таблицу»)
✅ Колонка «1С» в data.php: ✓/✗/– по последнему статусу из api_send.log; обновление после resend
✅ Окно «JSON для 1С» в data.php: просмотр, правка и отправка payload из json_api/ (клик по имени файла)
✅ Resizable-столбцы в data.php
✅ Автотесты (test.php, 8 фикстур, 247 assertions — MoyAgent + SmartTravel)
✅ SFTP-синхронизатор встроен в обработку — при «Запустить» и автообработке (cURL+SFTP)
✅ SmartTravel PUSH+PULL: парсер ЖД-билетов, webhook.php, PullSync с прокси, единый парсер для двух режимов
✅ Справочники: подстановка UID (ReferenceManager) + импорт выгрузок 1С кнопкой «Загрузить справочники» (ReferenceImporter)
✅ Страница Setup под паролем: три блока по поставщикам (XML из папки, обмен через API, отправка в 1С), загрузка справочников
В ожидании (⏳)
⏳ Сетевой доступ к SFTP-серверу — администратор сети должен открыть порт 22 с сервера парсера к 10.4.175.11
Известные проблемы (⚠️)
⚠️ Retry при отправке в 1С опционален (api.retry_attempts); при 0 — одна попытка
⚠️ data.php — серверный рендеринг — может быть медленным
⚠️ SFTP-сервер 10.4.175.11 недоступен с сервера парсера (все порты timeout)
⚠️ service_classes.json не импортируется — в выгрузке КлассыАвиаЖДбилетов.txt нет поля UID (UID и не нужен: в 1С поле не уходит)
⚠️ CARRIER у SmartTravel — наименование перевозчика («ЗАО ТК "ГСЭ"»), а не IATA-код, поэтому UID из airlines не находится (WARNING)
⚠️ Колонка «Клиент» в data.php пустая — после enrich() CLIENT = null (контрагента определяет 1С)
⚠️ agents.json без UID — в выгрузке 1С его нет, в ORDER подставляется код агента
⚠️ uid_profile в config/settings.json сейчас test — при установке на прод поставить prod (иначе SUPPLIER уйдёт с тестовым UID)
11. Последние изменения
Дата	Действие	Файлы
2026-12-23	Шапка: шестерёнка настроек справа; дата справочников в строке статуса панели. Версия 2.11	index.php, data.php, api_logs.php, test.php, setup.php, assets/style.css, config/version.php, README.md
2026-12-23	Логи API: «Система», колонки «Отправитель» и «Получатель», способ связи «API». Версия 2.10	api_logs.php, core/ExternalLog.php, config/version.php, README.md
2026-12-23	Setup: три блока — обработка XML из папки, обмен через API, отправка в 1С. Версия 2.9	setup.php, core/SendPolicy.php, core/Processor.php, webhook.php, api.php, config/version.php, README.md
2026-12-23	Галка «Обмен с поставщиком» отключает только SFTP/API/webhook; XML из папки обрабатываются	core/Processor.php, core/SendPolicy.php, setup.php
2026-12-23	Setup: галка «Обмен с поставщиком» полностью отключает SFTP/PULL/webhook, разбор файлов и отправку в 1С. Версия 2.8	setup.php, core/SendPolicy.php, process.php, core/Processor.php, webhook.php, config/version.php, README.md
2026-12-23	Логи API: проверка 1С при тесте/resend, ответ «1С ответила», пункт Настройки в шапке, галки колонок и фильтров в settings.local.json. Версия 2.7	api.php, api_logs.php, core/ApiSender.php, core/ExternalLog.php, core/SettingsStore.php, index.php, data.php, test.php, config/version.php, README.md
2026-12-23	Логи API: журнал внешних обращений api_ext.log, понятные пояснения, тех. колонка, динамические галки. Версия 2.6	core/ExternalLog.php, api_logs.php, core/ApiSender.php, core/SftpSync.php, core/PullSync.php, webhook.php, config/version.php, README.md
2026-12-23	HEAD в 1С только если найдены входные файлы; пустой цикл проверки папок 1С не дергает. Интервал проверки файлов 60 с. Версия 2.5	core/Processor.php, config/version.php, README.md
2026-11-30	На index.php справа: «Справочники от {last_import}» рядом с ⚙	index.php, assets/style.css
2026-11-30	Выкладка 2.3: не пишем «Автосинхронизация справочников отключена»; старые строки скрыты (drop)	process.php, core/Logger.php, config/version.php
2026-11-30	Выкладка 2.2: логи API/Setup/Служебные; SUCCESS с билет|АК|пассажир; тест-заказ в «Обработка файлов»; модалка Битрикс24; CAPS→вокзал	api.php, data.php, assets/style.css, core/*, config/version.php, README.md
2026-11-30	Журнал: не пишем «загружено парсеров» и «нет новых файлов»; при наличии файлов — строка по поставщику; старый шум скрыт (drop)	core/ParserManager.php, core/Processor.php, core/Logger.php
2026-11-30	SUCCESS в «Обработка файлов»: после «обработан ->» номер билета | АК | пассажир (из PRODUCTS), затем JSON	core/Processor.php
2026-11-30	Логи: API 1С без «Неожиданный HTTP-код/Ответ» → «Код: N. …»; Setup без «снята/поставлена галка»; строки «Импорт …» в панель «Служебные»	core/ApiSender.php, api.php, core/Logger.php
2026-11-30	ЖД: при ServicePrice или AdditionalPrice в TAXES две строки — тариф и SERVICE (НДС 20% на сервисе). Нулевые поля не порождают пустой SERVICE. Версия 2.1	parsers/SmartTravelParser.php, config/version.php
2026-11-30	ЖД: тип «ЖДбилет» / 000000002. В CARRIER при отправке UID «РЖД — ЦИФРОВЫЕ ПАССАЖИРСКИЕ РЕШЕНИЯ»; в таблице SmartTravel остаётся текстовое название. AGENT и CLIENT по-прежнему null. Версия 2.0	parsers/SmartTravelParser.php, core/ApiSender.php, core/TestOrder.php, config/version.php
2026-11-30	Тестовый запрос: кнопки типа и поставщика, авиа без вокзалов, агент 161, сбор и комиссия, рандом и ручные суммы, ответ 1С рядом с «Отправить». Версия 1.9	core/TestOrder.php, api.php, data.php, assets/style.css, config/version.php
2026-11-30	data.php: кнопка «Тестовый запрос» — попап (авиа/ЖД/EMD/отель и поставщик), JSON `test_{папка}_….json`, строка светло-розовая, отправка в 1С. Версия 1.8	core/TestOrder.php, api.php, data.php, assets/style.css, core/SendPolicy.php, core/DataTableHelpers.php, config/version.php
2026-11-30	Интервал автообработки в settings.json по умолчанию 60 с. ZIP Setup: config/settings.json — слитые текущие настройки (SettingsStore::load), файл на сервере не переписывается. Версия 1.7	config/settings.json, core/SetupDataExport.php, config/version.php
2026-11-30	Бронь без выписки не уходит в заказ; пустой бланк багажа склеивается с билетом; EMD с тем же номером, что у билета, — один продукт. Версия 1.6	parsers/MoyAgentParser.php, core/Processor.php, core/ApiSender.php, test.php, config/version.php
2026-11-30	Неявный EMD получает купоны основного билета (1С: НаправлениеПерелета не объект при пустых COUPONS). Старые json добирают маршрут в prepareForApi. Версия 1.5	parsers/MoyAgentParser.php, core/ApiSender.php, config/version.php
2026-11-30	EMD: PRODUCT_TYPE.CODE 000000001 как у авиа; prepareForApi правит уже сохранённые json (был 000000002, 1С искала SEGMENTS). Версия 1.4	parsers/MoyAgentParser.php, core/ApiSender.php, config/version.php
2026-11-30	Галки Setup / last_run / порядок колонок → settings.local.json (SettingsStore); git pull больше не сбрасывает; версия 1.3	core/SettingsStore.php, api.php, process.php, Processor, setup/data/webhook/…, .gitignore, config/version.php
2026-11-30	data.php: колонка «1С» (второй столбец) — ✓/✗/– по последнему OK/ERROR/SKIP из api_send.log; data_rows мержит api_status; после resend иконка обновляется	core/ApiSender.php, api.php, data.php, assets/style.css
2026-11-17	WARNING/ERROR API 1С: в сообщение сразу вставляется тело ответа сервера (до 500 символов), без отсылки к колонке «Ответ сервера»	core/ApiSender.php
2026-11-17	Setup: гибрид загрузки справочников (.txt с диска или из import/); index: три независимых журнала (файлы / запуски / служебные), Logger::getChannelLinesChunk; убран баннер «Начата обработка»	setup.php, api.php, index.php, assets/app.js, assets/style.css, core/Logger.php, core/Processor.php
2026-11-16	Чистка: убраны debug-записи Processor→debug-edd969.log; bugs/ в .gitignore; logs/.gitkeep; версия 1.2	core/Processor.php, .gitignore, logs/.gitkeep, config/version.php
2026-11-16	В подвал всех страниц: mailto denis.kuritsyn@rstls.ru	index.php, data.php, api_logs.php, setup.php, test.php, assets/style.css
2026-11-16	Версия в шапке всех страниц из config/version.php (старт 1.1); при выкладках увеличивать	config/version.php, index.php, data.php, api_logs.php, setup.php, test.php, assets/style.css
2026-11-16	Setup: ZIP-выгрузка данных на ПК — «Скачать данные» (refs/settings/json + 100 input) и «Полный клон» (+весь input + logs)	core/SetupDataExport.php, api.php, setup.php, docs
2026-11-16	Git: settings.json с паролями остаётся в репозитории; references/*.json, входные файлы и результаты — вне git (gitignore + rm --cached); деплой не затирает серверные данные	.gitignore, config/settings.json, docs
2026-10-13	Setup: секция «Диагностика» — кнопка «Проверить» (сеть 1С/SFTP/SmartTravel и права записи в рабочие папки), api.php?action=setup_diagnostics	core/SetupDiagnostics.php, api.php, setup.php, assets/style.css
2026-10-02	MoyAgent: явная такса air_tax code="EMD" без emd_ticket_doc выделяется в отдельный EMD-продукт (номер {билет}-emd, EMD_NAME «EMD», сумма только по таксе), включая возвраты; stripTicketPrefix сохраняет суффикс -emd; в buildEmdSaleProducts/buildEmdRefundProducts передан $orderId (RESERVATION_NUMBER собирался без номера заказа)	parsers/MoyAgentParser.php, core/ApiSender.php, test.php, tests/fixtures/
2026-10-01	Лог изменения галок: setup_save сравнивает старые и новые значения и пишет по строке на каждое изменение («снята/поставлена галка «Возвраты» у «МА авиа»»); такие строки выделены в журнале цветом (log-line--setup)	api.php, assets/style.css, setup.php, assets/app.js
2026-10-01	Журнал настроек на setup.php: окно со строками app.log по импорту справочников, сохранению галок и пропускам отправки; Logger::getFilteredLinesChunk + api.php?action=setup_logs (опрос 3 с, подгрузка истории при прокрутке)	core/Logger.php, api.php, setup.php, assets/style.css
2026-10-01	Страница Setup под паролем (settings.setup.password): перенесена кнопка «Загрузить справочники», добавлены галки «Продажи/Возвраты/Обмены» по поставщикам; выключенный тип в 1С не отправляется (SKIP в api_send.log), кнопка ⚙ на index.php	core/SendPolicy.php, setup.php, core/Processor.php, core/ApiSender.php, api.php, index.php, assets/app.js, assets/style.css, config/settings.json
2026-09-18	MoyAgent: RESERVATION_NUMBER = «PNR - ord_id» (пример GYM76H - 1253510898178); INVOICE_NUMBER без изменений	parsers/MoyAgentParser.php, test.php
2026-09-17	Журнал: два окна (События / Служебные), подгрузка истории при скролле; api_logs — мягкая отметка ERROR; пояснения ошибок 1С (UID и др.)	index.php, assets/app.js, assets/style.css, core/Logger.php, api.php, core/ApiSender.php, api_logs.php
2026-09-17	В payload 1С AGENT всегда null; в api_logs.php у ERROR — галочка «Обработано» (localStorage, серая строка)	core/ApiSender.php, api_logs.php
2026-09-14	В git: обновлённый input/test.xml; структура input/moyagent (+ .gitkeep); удалён test_refund.xml; заглушка агента 999	input/, .gitignore, core/ReferenceManager.php
2026-09-14	Заглушка ненайденного агента: код 045 → 999 («Агент не найден»)	core/ReferenceManager.php
2026-09-14	Тестовые XML без ПДн: input/test.xml (продажа, 4 сегмента) и input/test_refund.xml (возврат того же билета 9990001112223, пассажир Тестов Тест Тестович)	input/test.xml, input/test_refund.xml
2026-09-14	Стабильные UID: ORDER от ord_id, PRODUCT от номера билета (UUID v5); продажа и возврат одного билета → один PRODUCT.UID; повторный parse → те же UID	core/Utils.php, parsers/MoyAgentParser.php, parsers/SmartTravelParser.php, test.php
2026-09-14	Импорт справочников: early-log API, set_time_limit/memory, try/catch и понятные HTTP-ошибки в UI; после успеха удаляются *.txt из import/ и пишется references.last_import; дата на data.php	api.php, assets/app.js, core/ReferenceImporter.php, data.php
2026-09-11	PAYMENTS.INVOICE = fare+taxes продукта, а не payment@amount заказа: иначе 1С прибавляла service_fee из COMMISSIONS поверх платежа, в котором сбор уже был	parsers/MoyAgentParser.php
2026-09-11	Папка json_api/ с payload в формате 1С (ApiSender::writeApiPayload) + окно «JSON для 1С» в data.php по клику на имя файла: просмотр, правка, «Сохранить и отправить в 1С» (resend source=api); clear_json чистит обе папки	core/ApiSender.php, core/Processor.php, api.php, data.php, .gitignore, json_api/.gitkeep
2026-09-11	Убраны WARNING по service_classes (SERVICE_CLASS собирается без поиска UID) и по неудачной установке прав; логгеры выставляют права и на уже существующие файлы	core/ReferenceManager.php, core/Utils.php, core/Logger.php, core/ApiSender.php, core/SftpSync.php, core/PullSync.php, webhook.php
2026-09-11	Ненайденный агент уходит как 045 «Агент не найден» вместо ФИО; uid_profile = test + ключ-подсказка _uid_profile_hint	core/ReferenceManager.php, config/settings.json
2026-09-11	NUMBER/RELATED_TICKET_NUMBER в POST без кода авиакомпании; пустой CODE таксы → «Тариф»; ensureOwnership делает chmod 660/775	core/ApiSender.php, core/Utils.php
2026-09-11	ORDER.CLIENT = null вместо UID «РС ТЛС ООО» (удалены CLIENT_CODE и resolveClientUid); кириллический alias для агента 055 «Elena Shishkina»	core/ReferenceManager.php, core/ApiSender.php, core/ReferenceImporter.php, references/agents.json
2026-09-10	prepareForApi: DEPARTURE_DATETIME/ARRIVAL_DATETIME из DATE+TIME; uid_test у moyagent + references.uid_profile (prod/test)	core/ApiSender.php, core/ReferenceManager.php, core/ReferenceImporter.php, references/suppliers.json, config/settings.json
2026-09-10	ApiSender::prepareForApi — перед POST в 1С справочники CLIENT/SUPPLIER/CARRIER/CURRENCY/аэропорты сворачиваются в плоский UID (как в *_export.json); из купонов убираются AIRLINE/SERVICE_CLASS; возвращён json/.gitkeep	core/ApiSender.php, json/.gitkeep
2026-09-10	Города/страны в импорте, suppliers и clients из Контрагенты.txt потоковым чтением (белый список + мерж ручных правок + подсказка в файле), CLIENT = UID «РС ТЛС ООО», CARRIER → объект {UID,CODE,NAME}, исправлен баг `[object Object]` в колонке «Перевозчик»	core/ReferenceImporter.php, core/ReferenceManager.php, core/DataTableHelpers.php
2026-09-10	Импорт справочников из выгрузки 1С: папка references/import/, ReferenceImporter, кнопка «Загрузить справочники», агенты по коду вместо UID, aliases при поиске, предупреждения справочников больше не переводят файл в Error/; убрана отладочная запись в debug-edd969.log	core/ReferenceImporter.php, core/ReferenceManager.php, core/Processor.php, core/Utils.php, api.php, index.php, assets/app.js, .gitignore
2026-03-25	Права владения ext_kuritsyn:bitrix: `ensureOwnership()`, `ensureDirectory()` во всех файлах, создающих файлы/папки (10 PHP-файлов)	core/Utils.php, core/Processor.php, core/Logger.php, core/ApiSender.php, core/SftpSync.php, core/PullSync.php, webhook.php, sftp_sync.php, process.php, api.php
2026-03-25	Документация в `docs/` (четыре `.md` + зеркала `.txt`); `sync-docs-to-txt.php` обновляет `docs/*.txt`; правила Cursor, README и nextstep на пути `docs/*`	docs/, scripts/sync-docs-to-txt.php, .cursorrules, .cursor/skills/context-keeper.md, .cursor/skills/update-structure/SKILL.md, README.md, nextstep.md
2026-03-17	SmartTravel PUSH+PULL: парсер ЖД, PullSync (API+прокси), webhook.php, SmartTravelConstants, тесты	SmartTravelParser.php, SmartTravelConstants.php, PullSync.php, webhook.php, Processor.php, process.php, Utils.php, settings.json, test.php
2026-03-13	Зачёт и Связ.билет: buildPaymentsFromXml из xml->payments, tkt_fop ПК/БИЛЕТ→TYPE=TICKET, EXCH в analyzeOrderType	parsers/MoyAgentParser.php, MoyAgentConstants.php
2026-03-13	SFTP timeout 5→2с (CONNECTTIMEOUT=1), автообработка сохраняется при навигации (localStorage), AbortController для fetch	core/SftpSync.php, assets/app.js
2026-03-13	SFTP встроен в pipeline: runSftpSync в runProcessing, кнопка «Запустить» и автообработка забирают XML с SFTP	process.php, assets/app.js
2026-03-13	Кнопка «Очистить таблицу» удаляет все JSON из json/ (api.php clear_json, data.php)	api.php, data.php
2026-03-13	Справочник MoyAgentConstants, маппинги (типы пассажиров, пол, классы, type_id, GDS, тип перелёта), FLIGHT_TYPE/GDS в JSON, 6 колонок в data.php (55→60)	parsers/constants/MoyAgentConstants.php, parsers/MoyAgentParser.php, data.php
2026-03-13	4 поля пассажира (дата рождения, пол, тип документа, номер документа) из XML в JSON и таблицу (51→55 колонок)	parsers/MoyAgentParser.php, data.php
2026-03-13	Футер привязан к правому нижнему углу экрана (position: fixed)	assets/style.css
2026-03-13	Исправлены тесты + фикстура 125358954718 (7 фикстур, 153 assertions)	test.php, tests/fixtures/
2026-03-13	Сводка тестов в одну строку, кнопка справа	test.php
2026-03-13	Максимально минимальные отступы на test.php	test.php
2026-03-13	Минимальные отступы во всём интерфейсе	assets/style.css
2026-03-13	Единый компактный стиль на всех страницах (compact header + wide layout)	style.css, index.php, api_logs.php, test.php
2026-03-13	EMD без номера и с нулевой суммой пропускаются (не попадают в JSON)	parsers/MoyAgentParser.php
2026-03-13	Удалено поле EMD_VALUE (EMD значение) из JSON-продуктов и таблицы	parsers/MoyAgentParser.php, data.php
2026-03-13	data.php: фильтр по таблице, сортировка (дата выписки/загрузки), выгрузка в XLSX (SheetJS)	data.php
2026-03-13	Исправления MoyAgentParser: original_prod_id по tkt_number, использование reservationsMap, тесты под EMD как отдельные продукты	parsers/MoyAgentParser.php, test.php
2026-03-10	SFTP-синхронизатор: cURL+SFTP, автономный модуль	core/SftpSync.php, sftp_sync.php
2026-03-10	Настройки SFTP в settings.json (секция sftp)	config/settings.json
2026-03-03	Тесты обновлены под V5 (5 фикстур, ~109 assertions)	test.php
2026-03-03	MoyAgentParser V5: конъюнкции + маппинг	MoyAgentParser.php
2026-03-03	data.php: formatAgent, даты сегментов	data.php
2026-02-26	Автотесты test.php (4 фикстуры)	test.php
2026-02-26	Рефакторинг UUID → Utils.php	Utils.php, парсеры
2026-02-26	Исправлен баг resend (dead code)	api.php
2026-02-26	Resizable-столбцы, ext-curl	data.php, style.css
12. Соглашения по коду
PHP: 7.0 синтаксис — array() вместо [], без type hints
UUID: только через Utils (generateUUID / orderUID / productUID), require core/Utils.php
Комментарии: на русском
JSON: JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
Новый парсер: parsers/XxxParser.php implements ParserInterface + input/folder/
CSS: BEM-нотация
JS: ES5 (совместимость), fetch API
13. Безопасность и деплой

**Что в git:** код (PHP/JS/CSS/docs), `config/settings.json` **с паролями** (api, sftp, setup), структура папок через `.gitkeep`, тестовый `input/test.xml`.

**Что не в git (только на сервере / вручную на ПК):**
- `references/*.json` — актуальные справочники (после импорта на сервере); в репозитории пустая `references/` + `import/.gitkeep`
- `references/import/*.txt` — выгрузки 1С
- `input/**` рабочие XML/JSON поставщиков (кроме `.gitkeep` и `input/test.xml`)
- `json/`, `json_api/` — результаты обработки
- `logs/`, `config/sftp_last_run.txt`

**Деплой:** `git pull` на сервер обновляет код и settings; справочники, входные файлы и результаты на сервере **не затираются**. На ПК актуальные refs и файлы переносятся вручную. Дата импорта на Setup (`references.last_import`) обновляется при успешной кнопке «Загрузить справочники»; при pull с GitHub подпись может откатиться к дате из репозитория, пока снова не импортируете.

**Следующий этап (не сделано):** ночная автоактуализация справочников — нужен либо HTTP-сервис 1С (`syncAll`), либо регламент 1С, кладущий файлы в `import/` + отдельный ночной cron (не `auto_sync` на каждый `process.php`).

config/settings.json — в git с паролями; серверные runtime-поля — в config/settings.local.json (не в git)
config/sftp_last_run.txt — не в git, пишется при SFTP
API и SFTP пароли хранятся в settings.json открытым текстом
Пароль страницы Setup — settings.json → setup.password (открытым текстом, первый уровень защиты: только чтобы сотрудники не заходили в настройки)
SSL верификация отключена в ApiSender (внутренняя сеть)
SSH host key проверка отключена в SftpSync (внутренняя сеть)
ext-curl обязателен (с поддержкой SFTP/libssh2 для синхронизации)
14. Контекст для AI-ассистента
Критические правила
Документация: при изменении `docs/SisPrompt.md`, `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md` или `docs/structure.md` выполнять в корне `php scripts/sync-docs-to-txt.php` — обновляются одноимённые `docs/*.txt` (UTF-8, содержимое совпадает с `.md`; удобно для сред, где нужен plain text).
Все файлы/папки, создаваемые PHP: владелец `ext_kuritsyn`, группа `bitrix`, права 660 (файлы) / 775 (папки). Использовать `Utils::ensureOwnership()` и `Utils::ensureDirectory()`. chmod выполняется всегда, даже если chown недоступен (под bitrix это норма — доступ даёт общая группа). Неудачи не логируются: под bitrix chown запрещён штатно, и запись об этом засоряла app.log. На Windows ensureOwnership() ничего не делает. Логгеры (Logger, ApiSender, SftpSync, PullSync, webhook.php) вызывают ensureOwnership() на новом файле и один раз за запрос — чтобы права подтянулись и у логов, созданных до этого правила.
UUID — только Utils::generateUUID() / generateUUIDFromKey() / orderUID() / productUID(); require core/Utils.php
ORDER.UID = orderUID(папка_поставщика, INVOICE_NUMBER); PRODUCTS[].UID = productUID(папка, номер_билета) — детерминированно (продажа и возврат одного билета совпадают)
Processor поддерживает glob(*.xml + *.json) — для XML и JSON поставщиков. HEAD в 1С (`isAvailable`) только если входные файлы найдены; пустой цикл проверки папок 1С не опрашивает
Внешние обращения (1С, поставщики, входящие webhook) писать через ExternalLog::write в logs/api_ext.log: понятный message и tech без паролей. Страница api_logs.php не знает список поставщиков заранее
Retry при отправке в 1С: api.retry_attempts (0 = одна попытка); переотправка через 🔄 в data.php
app.js обслуживает только index.php; data.php, api_logs.php и setup.php имеют встроенные скрипты
На setup.php три независимых блока: `xml_enabled` (обработка XML/JSON из папки), `enabled` (обмен через API: SFTP/PULL/webhook), `sale`/`refund`/`exchange` (отправка в 1С). Снятая галка типа услуги = SKIP в api_send.log. Нет ключа — галка включена. Новый парсер подхватывается автоматически (список от ParserManager)
SFTP встроен в runProcessing(); sftp_sync.php — standalone для отдельного запуска
ext-curl обязателен (+ поддержка SFTP через libssh2)
settings.json в git (пароли/API); runtime (last_run, галки, interval, колонки) — в settings.local.json через SettingsStore
SUPPLIER берётся из getSupplierName(), НЕ из air_ticket_prod[@supplier]
AGENT берётся из air_ticket_doc[@issuingAgent], НЕ из air_ticket_prod[@issuingAgent]
BOOKING_AGENT берётся из reservation[@bookingAgent]
RESERVATION_NUMBER = `{rloc} - {ord_id}` через buildReservationNumber(); INVOICE_NUMBER = ord_id отдельно
Конъюнкции группируются через emd_ticket_doc[@main_prod_id]
EMD бывает двух видов: бланк (emd_ticket_doc) и явная такса air_tax[@code=EMD] без бланка. Второй вид уходит отдельным продуктом с синтетическим номером {билет}-emd, сумма берётся только из таксы, на билете остаются тариф и прочие таксы. Если у группы есть реальный emd_ticket_doc, явную таксу не делим
PAYMENTS.INVOICE = fare+taxes продукта (не payment@amount заказа): в XML сумма оплаты уже включает service_fee, а сбор уходит в COMMISSIONS — иначе 1С учитывает его дважды
Справочники: гибрид — .txt с диска (Setup) или уже лежащие в references/import/ («Из папки на сервере»); api.php?action=import_references требует сессию Setup; после успеха *.txt удаляются, дата — references.last_import
Журнал index: три канала logs?channel=files|runs|service; независимый infinite scroll; история в logs/app.log
Если после клика в app.log нет строки «API: запрос import_references» — запрос не дошёл до PHP (прокси/таймаут/старый фронт); при HTTP-ошибке статус на панели покажет код
Справочники: AGENT/BOOKING_AGENT — объект {CODE, NAME} без UID (в выгрузке 1С у агентов UID нет); ненайденный агент уходит как 999 «Агент не найден» (ReferenceManager::UNKNOWN_AGENT_CODE), ФИО в CODE не отправляется — 1С такой заказ отклоняет
Справочники: ненайденный код — WARNING в app.log, файл всё равно уходит в Processed/ (в Error/ НЕ переводится)
Справочники: поле aliases — дополнительные написания для поиска («руб.» ↔ RUB, латиница у агентов)
Справочники: CLIENT в ORDER — всегда null (ТЗ допускает), код из файла поставщика отбрасывается; clients.json остаётся справочно
Справочники: в json/ после enrich() поля справочников — объекты {UID,CODE,NAME}; в HTTP POST в 1С ApiSender::prepareForApi() сворачивает их в плоский UID (CLIENT, SUPPLIER, CARRIER, CURRENCY, DEPARTURE_AIRPORT, ARRIVAL_AIRPORT). Ровно то, что уходит в 1С, лежит в json_api/ — эту папку и надо смотреть при разборе отказов 1С, json/ для таблицы
Справочники: suppliers.json и clients.json собираются из Контрагенты.txt по белому списку ReferenceImporter::getContractorRefMap(); полный contractors.json не создаётся (файл ~24 МБ)
Справочники: чтобы добавить поставщика — дописать в suppliers.json запись с code (папка парсера), name (наименование из 1С) и пустым uid; при следующем импорте UID подставится сам, ручные поля не затираются
Справочники: первая запись suppliers.json / clients.json — подсказка без поля code, findByCode() её игнорирует
data.php formatRefValue() — поля справочников (SUPPLIER, CARRIER, CURRENCY) после enrich() объекты, до enrich() строки; функция обрабатывает оба варианта
data.php formatAgent() — антидубль: если CODE===NAME → одно значение
data.php даты — все сегменты через запятую, не первый/последний
SFTP и PullSync вызываются из runProcessing() перед Processor; единый pipeline при «Запустить» и автообработке
SmartTravel: PUSH через webhook.php?supplier=smarttravel (POST), PULL через PullSync (GET + Basic Auth + прокси)
SmartTravel: переключение mode в settings.json ("pull"/"push"), один парсер определяет режим по JSON-ключам
SmartTravel: processSingleFile() — немедленная обработка одного файла (webhook/PullSync)
SFTP-путь относительный (от домашней директории пользователя, формат ~/remote_path/)
Тестовые фикстуры — реальные имена
Фикстуры названы по номерам заказов (ord_id из XML), не по типу теста:

125358843227 — простая продажа (без конъюнкций)
125358829987 — мульти-пассажир (3 билета)
125358832021 — конъюнкция EMD (2 air_ticket_prod → 1 PRODUCT)
125358832769 — возврат REF с penalty
125359005865 — 5 конъюнкций (10 air_ticket_prod → 5 PRODUCTS), ключевой тест V5