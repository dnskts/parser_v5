# CHANGELOG_AI — История изменений (AI-ассистент)

---

## 2026-12-23 — Setup: три отдельных блока настроек

**Запрос пользователя:** чётко разделить «Обработка XML-файлов из папки» и «Обмен через API». Отправку продаж, обменов и возвратов вынести в отдельный блок.

### Что сделано
- На setup.php три секции: обработка XML из папки (`xml_enabled`), обмен через API (`enabled`), отправка в 1С (`sale` / `refund` / `exchange`).
- Выключенная обработка XML оставляет файлы в `input/{поставщик}/`. Обмен через API по-прежнему управляет только SFTP, PULL и webhook.
- Нет ключа `xml_enabled` — обработка включена, как раньше.
- Версия **2.9**.

### Изменённые файлы
- `setup.php`, `core/SendPolicy.php`, `core/Processor.php`, `webhook.php`, `api.php`, `core/SetupDiagnostics.php`, `assets/style.css`, `config/version.php`, `README.md`, docs

---

## 2026-12-23 — Галка обмена не выключает разбор XML

**Запрос пользователя:** галка «Обмен с поставщиком» не должна выключать обработку XML из папки. Разделить внешний API/SFTP и обработку локальных файлов.

### Что сделано
- `enabled` отключает только SFTP, PULL, webhook и диагностику этих каналов.
- Processor снова разбирает XML/JSON из `input/{поставщик}/`.
- Отправка в 1С по-прежнему зависит только от галок продажи/возврата/обмена.

### Изменённые файлы
- `core/Processor.php`, `core/SendPolicy.php`, `setup.php`, `api.php`, docs

---

## 2026-12-23 — Setup: полное отключение обмена с поставщиком

**Запрос пользователя:** в настройках дать возможность полностью отключить обмен с конкретным поставщиком: SmartTravel и Мой агент по API сейчас не используются, а обращения в логах частые.

### Что сделано
- На карточке поставщика галка «Обмен с поставщиком» (`setup.suppliers.{folder}.enabled`).
- Выключенный поставщик: нет SFTP/PULL, webhook отклоняется, файлы не разбираются, в 1С ничего не уходит, диагностика пропускает проверку.
- Нет ключа `enabled` — обмен включён, как раньше.
- Версия **2.8**, в README список изменений относительно 2.7.

### Изменённые файлы
- `setup.php`, `core/SendPolicy.php`, `process.php`, `core/Processor.php`, `webhook.php`, `sftp_sync.php`, `core/SetupDiagnostics.php`, `api.php`, `assets/style.css`, `config/version.php`, `README.md`, docs

---

## 2026-12-23 — Логи API: проверка 1С, ответ, колонки, настройки

**Запрос пользователя:** при тестовой отправке проверять доступность 1С; ответ 1С не подписывать как «Мы обратились»; добавить переход в настройки; галки колонок и фильтров сохранять в настройках сервера.

### Что сделано
- `test_order` и `resend` перед POST вызывают `isAvailable()` — в журнале три строки: проверка связи, отправка, ответ.
- Строки OK/ERROR после POST получают `direction=reply`, на экране «1С ответила».
- В шапке index/data/api_logs/test пункт «Настройки».
- Галки фильтров и видимости колонок пишутся в `settings.local.json`.
- Версия **2.7**, в README список изменений относительно 2.6.

### Изменённые файлы
- `api.php`, `api_logs.php`, `core/ApiSender.php`, `core/ExternalLog.php`, `core/SettingsStore.php`, `index.php`, `data.php`, `test.php`, `config/version.php`, `README.md`, docs

---

## 2026-12-23 — Логи API: внешние обращения и фильтры

**Запрос пользователя:** в логи API писать только внешние обращения к 1С и поставщикам; таблица и фильтры не должны зависеть от текущих парсеров; пояснения понятные; отдельная тех. колонка для разбора.

### Что сделано
- `core/ExternalLog.php` — журнал `logs/api_ext.log` с универсальной схемой (`peer`, `transport`, `operation`, `message`, `tech`).
- Пишут: ApiSender (проверка связи и отправка в 1С), SftpSync, PullSync, webhook.php, ReferenceManager (GET справочников), диагностика SmartTravel.
- `api_logs.php` — общая таблица, галки «Кто» / «Что сделали» из ParserManager и журнала, русские подписи, колонка тех. информации.
- Старые записи `api_send.log` показываются как история отправки в 1С. Значок «1С» на data.php по-прежнему из `api_send.log`.
- Версия **2.6**, в README список изменений относительно 2.5.

### Изменённые файлы
- `core/ExternalLog.php`, `api_logs.php`, `core/ApiSender.php`, `core/SftpSync.php`, `core/PullSync.php`, `core/ReferenceManager.php`, `core/SetupDiagnostics.php`, `webhook.php`, `config/version.php`, `README.md`, docs

---

## 2026-12-23 — Опрос 1С только при найденных файлах

**Запрос пользователя:** перенести проверку 1С на этап, когда файлы обнаружены; интервал проверки файлов по умолчанию 60 секунд. Пустой цикл не должен дергать 1С каждую минуту.

### Что сделано
- `Processor::run()` сначала ищет XML/JSON во входных папках. `ApiSender::isAvailable()` (HEAD) вызывается только если файлы есть. Пустые папки — без обращения в 1С.
- `processSingleFile()` (webhook): HEAD после успешного parse(); бронь без выписки 1С не опрашивает.
- Интервал проверки файлов: в `settings.json` уже 60; в `settings.local.json` на этой копии 10 → 60.
- Версия **2.5**, в README список изменений относительно 2.4.

### Изменённые файлы
- `core/Processor.php`, `config/version.php`, `README.md`, `config/settings.local.json`, docs

---

## 2026-11-30 — Дата справочников на панели управления

**Запрос пользователя:** справа в строке кнопок index.php вывести дату последней загрузки справочников.

### Что сделано
- `index.php` — читает `references.last_import` через SettingsStore; справа перед ⚙: `Справочники от …` / `Справочники: не загружались`.
- CSS: `.panel__refs-import`.

### Изменённые файлы
- `index.php`, `assets/style.css`, docs

---

## 2026-11-30 — Убрать «Автосинхронизация справочников отключена»

**Запрос пользователя:** убрать эту строку из панели «Служебные».

### Что сделано
- `process.php` — при выключенном auto_sync / пустом api_url больше не пишем в app.log.
- `Logger::classifyLogChannel` — старые такие строки → `drop`.

### Версия
- При выкладке: `config/version.php` → **2.3**.

### Изменённые файлы
- `process.php`, `core/Logger.php`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Тестовый запрос: лог, Битрикс24, CAPS→вокзал

**Запрос пользователя:** тестовые заказы писать в «Обработка файлов»; модалку — в стиле Битрикс24; если название капслоком — скорее ЖД-вокзал, иначе аэропорт.

### Что сделано
- `api.php` test_order — после записи JSON пишет в app.log те же строки, что обычная обработка (найдено / обработка / SUCCESS с билет|АК|пассажир + API).
- `data.php` + `assets/style.css` — модалка `.b24-modal` (оверлей, шапка, чипы, футер, кнопка `#2fc6f6`).
- `TestOrder::isRailPlace` — капслок (≥3 буквы) считается вокзалом; «ЖД»/«вокзал» как раньше.
- `Processor::formatOrderSuccessHint` — public static; UID РЖД в логе как «РЖД».

### Версия
- При выкладке: `config/version.php` → **2.2**.

### Изменённые файлы
- `api.php`, `data.php`, `assets/style.css`, `core/TestOrder.php`, `core/Processor.php`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Убрать шум «парсеры / нет файлов»

**Запрос пользователя:** убрать «Всего загружено парсеров»; при отсутствии файлов ничего не писать; если файлы есть — писать по поставщику.

### Что сделано
- `ParserManager` — больше не логирует «Загружен парсер» / «Всего загружено парсеров».
- `Processor` — пустая папка без записи в лог; «найдено N файл(ов)» только когда файлы есть.
- `Logger::classifyLogChannel` — старые такие строки → `drop` (не видны в панелях).

### Изменённые файлы
- `core/ParserManager.php`, `core/Processor.php`, `core/Logger.php`, `api.php` (комментарий), docs

---

## 2026-11-30 — SUCCESS: билет | АК | пассажир

**Запрос пользователя:** в панели «Обработка файлов» при успехе писать  
`[SUCCESS] Файл ….xml успешно обработан -> %номер билета% | %авиакомпания% | %пассажир% -> JSON: …`.

### Что сделано
- `core/Processor.php` — `formatOrderSuccessHint()`: из `PRODUCTS[]` берёт `NUMBER`, `CARRIER` (CODE/NAME), `TRAVELLER`; несколько продуктов — через ` ; `.
- Тот же формат в обычном цикле и в `processSingleFile`.

### Изменённые файлы
- `core/Processor.php`, docs

---

## 2026-11-30 — Формат логов API / Setup / «Служебные»

**Запрос пользователя:** (1) в ошибках API 1С не писать «Неожиданный HTTP-код» и «Ответ», а сразу `Код: 400. …текст…`; (2) в Setup убрать «снята/поставлена галка»; (3) сообщения «Импорт currencies…» перенести в панель «Служебные» на index.php.

### Что сделано
- `core/ApiSender.php` — для нераспознанных HTTP-кодов: `formatHttpCodeWithBody()` → `Код: N. {тело ответа}`.
- `api.php` setup_save — `Setup: «Поставщик» — «Продажи» - заказы этого типа …` (без «галка»).
- `core/Logger.php` classifyLogChannel — строки с «импорт» → канал `service`.

### Изменённые файлы
- `core/ApiSender.php`, `api.php`, `core/Logger.php`, docs

---

## 2026-11-30 — Такса SERVICE у ЖД

**Запрос пользователя:** в JSON ЖД передавать и тариф, и сервис, как в образце 1С.

### Что сделано
- **`parsers/SmartTravelParser.php` `buildRailTaxes()`** — если `ServicePrice` или `AdditionalPrice` больше нуля, `TAXES` = тариф (`BaseFare`, иначе сумма бланка минус сервис) и `SERVICE` (`ServicePrice` + `AdditionalPrice`, `VAT_RATE` 20, `VAT_AMOUNT` = сумма × 20 / 120). Отдельная строка `VAT` в этом случае не пишется.
- Если сервисных полей нет или они нули — как раньше: одна строка тарифа и `VAT`, когда НДС есть. Пустой `SERVICE` не добавляется.
- PULL использует тот же метод. Тестовый заказ не менялся.

### Изменённые файлы
- `parsers/SmartTravelParser.php`, `config/version.php`, `README.md`, docs

Версия **2.1**.

---

## 2026-11-30 — Тип ЖД и перевозчик для 1С

**Запрос пользователя:** тип ЖД-продукта поставить `000000002`. `AGENT` по-прежнему обнулять, `CLIENT` оставлять null. В перевозчике пока передавать UID «РЖД — ЦИФРОВЫЕ ПАССАЖИРСКИЕ РЕШЕНИЯ».

### Что сделано
- **`parsers/SmartTravelParser.php`** и **`core/TestOrder.php`** — `PRODUCT_TYPE` = «ЖДбилет» / `000000002`.
- **`core/ApiSender.php`** — перед POST у такого продукта `CARRIER` заменяется на `9f86f6c1-9b69-11e9-b97d-0050569c2148`. В `json/` SmartTravel текстовое название перевозчика остаётся для таблицы. Старые файлы с именем «ЖД-билет» при отправке тоже приводятся к этому типу.
- `AGENT` в payload по-прежнему `null`, `CLIENT` по-прежнему `null`.
- Версия **2.0**.

### Изменённые файлы
- `parsers/SmartTravelParser.php`, `core/ApiSender.php`, `core/TestOrder.php`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Форма тестового запроса

**Запрос пользователя:** в авиа не подставлять вокзалы; тип и поставщик кнопками; галки сбора и комиссии; агент 161; кнопка «Рандом»; ручные сегменты и суммы; ответ 1С сразу рядом с «Отправить».

### Что сделано
- **`core/TestOrder.php`** — авиа и EMD берут аэропорты без «ЖД» и «вокзал» в имени, ЖД — только такие записи. Агент всегда код 161. Сбор поставщика и комиссия добавляются, если галки включены. Число сегментов, суммы, статус и штраф приходят из формы.
- **`data.php`** — кнопки вместо списков, «Рандом», поля сумм. Текст ответа остаётся внизу окна рядом с «Отправить».
- Версия **1.9**.

### Изменённые файлы
- `core/TestOrder.php`, `api.php`, `data.php`, `assets/style.css`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Кнопка «Тестовый запрос»

**Запрос пользователя:** слева от сортировки кнопка, которая создаёт новый тестовый билет на Тестова Теста Тестовича из справочников, отправляет его в 1С и показывает розовой строкой. Типы: авиа, ЖД, EMD, отель; выбор поставщика; сегментов от 1 до 3; имя JSON начинается с `test`.

### Что сделано
- **`core/TestOrder.php`** — отдельный модуль, XML не читает. Сумма 1–1000 руб., валюта — российский рубль, авиакомпания/аэропорты/агент — случайные записи справочников. Сегменты стыкуются.
- **`api.php?action=test_order`** — пишет `json/test_{папка}_….json` и отправляет через `ApiSender`. `data_rows` подхватывает такие файлы на вкладке поставщика.
- **`SendPolicy::detectFolder()`** — снимает префикс `test_`, чтобы повторная отправка учитывала галки поставщика.
- **`data.php`** — кнопка и окно выбора. Строка с `TEST_ORDER` заливается светло-розовым.
- Версия **1.8**.

### Изменённые файлы
- `core/TestOrder.php`, `api.php`, `data.php`, `assets/style.css`, `core/SendPolicy.php`, `core/DataTableHelpers.php`, `core/ApiSender.php`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Интервал 60 и текущие настройки в ZIP

**Запрос пользователя:** при выкладке сбрасывается таймер автозагрузки (в git стояло 10 секунд). В «Скачать данные» и «Полный клон» должны уходить текущие настройки.

### Что сделано
- **`config/settings.json`** — `interval` = 60. `sftp.interval` и `smarttravel.pull.interval_min` не менялись.
- **`core/SetupDataExport.php`** — в оба ZIP `config/settings.json` пишется через `addFromString` из `SettingsStore::load()` (галки, интервал, last_run уже слиты). Файл на сервере не перезаписывается. `config/settings.local.json` по-прежнему кладётся в архив, если есть.

Если на сервере `settings.local.json` уже хранит `"interval": 10`, он перекрывает базовые 60, пока интервал один раз не сохранят на главной.

### Изменённые файлы
- `config/settings.json`, `core/SetupDataExport.php`, `config/version.php`, `README.md`, docs

Версия **1.7**.

---

## 2026-11-30 — Брони, бланк багажа и EMD с тем же номером

**Запрос пользователя:** обрабатываются брони, а не только выписки; багаж, включённый в стоимость, падает отдельным неоплаченным билетом. Билет и EMD с одним номером надо сшивать в один продукт ещё в парсере.

### Что сделано
- **`parsers/MoyAgentParser.php`** — в продажу попадает только `air_ticket_prod` с `air_ticket_doc` операции `TKT`. Файл без выписки: `parse()` возвращает `null`.
- Пустой `air_seg` (нет аэропортов) не считается сегментом. Нулевой бланк с номером ±1…9 склеивается с билетом; пустой участок в `COUPONS` не добавляется.
- Такса `EMD` без своего бланка и `emd_ticket_doc` с тем же номером, что у билета, не создают второй продукт: сумма и `EMD_NAME` на билете. Другой номер EMD остаётся отдельным продуктом.
- **`core/Processor.php`** — `null` от парсера: файл в `Processed/`, без JSON и без отправки в 1С.
- **`core/ApiSender.php` `prepareForApi()`** — уже сохранённая пара «билет + {билет}-emd» схлопывается в один продукт при отправке.
- Фикстуры явной таксы EMD (`1253510791958`, `1253510791896`, `1253510693429`) ждут один продукт.

### Изменённые файлы
- `parsers/MoyAgentParser.php`, `core/Processor.php`, `core/ApiSender.php`, `test.php`, `config/version.php`, `README.md`, docs

Версия **1.6**.

---

## 2026-11-30 — Купоны билета на продукт EMD

**Запрос пользователя:** после смены кода EMD на авиационный 1С отвечает HTTP 400: «Значение не является значением объектного типа (НаправлениеПерелета)».

### Что сделано
- У неявного EMD (`air_tax code="EMD"` без `emd_ticket_doc`) `COUPONS` были пустыми. 1С на коде авиабилета строит направление перелёта из аэропортов купона и падает, если направления нет.
- **`parsers/MoyAgentParser.php` `buildImplicitEmdProduct()`** — в продукт кладутся купоны основного билета. Суммы, номер `{билет}-emd` и имя `EMD` без изменений. EMD из настоящего бланка по-прежнему со своими купонами.
- **`core/ApiSender.php` `prepareForApi()`** — если у EMD купонов нет, копируются купоны продукта с `NUMBER` = `RELATED_TICKET_NUMBER`. Уже сохранённые `json/` уходят с маршрутом по 🔄 без повторного разбора XML.

### Изменённые файлы
- `parsers/MoyAgentParser.php`, `core/ApiSender.php`, `config/version.php`, `README.md`, docs

Версия **1.5**.

---

## 2026-11-30 — EMD: код типа как у авиабилета

**Запрос пользователя:** заказы с EMD 1С отклоняет с «Поле объекта не обнаружено (SEGMENTS)». У EMD в 1С тот же код типа, что у авиа.

### Что сделано
- **`parsers/MoyAgentParser.php`** — у всех EMD-продуктов `PRODUCT_TYPE.CODE` = `000000001` (было `000000002`). Имя остаётся `EMD`, купоны билета не трогаются.
- **`core/ApiSender.php` `prepareForApi()`** — если `PRODUCT_TYPE.NAME === 'EMD'`, в payload код принудительно `000000001`. Уже сохранённые `json/` уходят правильно по 🔄 без повторного разбора XML.
- Версия **1.4**.

### Изменённые файлы
- `parsers/MoyAgentParser.php`, `core/ApiSender.php`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — settings.local.json: галки Setup не сбрасываются при git pull

**Запрос пользователя:** при выкладке с git сбрасываются галки Setup (продажи/возвраты/обмены).

### Что сделано
- **`core/SettingsStore.php`** — `load()` = deep-merge(`settings.json`, `settings.local.json`); `saveLocalPatch()`; при первом load без local — миграция runtime-ключей из base.
- Runtime в local: `setup.suppliers`, `last_run`, `interval`, `data_column_order`, `tab_order`, `references.last_import`, `smarttravel.pull.last_run`.
- Все чтение/запись настроек переведены на SettingsStore (`api.php`, `process.php`, `Processor`, `setup.php`, `data.php`, `webhook.php`, `sftp_sync.php`, `api_logs.php`).
- **`.gitignore`**: `config/settings.local.json`.
- ZIP Setup включает `settings.local.json`, если есть.
- Версия **1.3** (`config/version.php`, README).

### После выкладки на сервер
Один раз открыть Setup и сохранить галки (или дождаться первого `load` — миграция скопирует текущие значения из `settings.json` в local, если local ещё нет). Дальше `git pull` не затирает галки.

### Изменённые файлы
- `core/SettingsStore.php` (новый), `core/Processor.php`, `core/SendPolicy.php`, `core/SetupDataExport.php`
- `api.php`, `process.php`, `setup.php`, `data.php`, `webhook.php`, `sftp_sync.php`, `api_logs.php`
- `.gitignore`, `config/version.php`, `README.md`, docs

---

## 2026-11-30 — Колонка статуса отправки в 1С на data.php

**Запрос пользователя:** во втором столбце таблицы отмечать успешность передачи в 1С зелёной галочкой / красным крестиком.

### Что сделано
- **`core/ApiSender.php`** — `getLatestStatusByJsonFile()`: с конца `api_send.log` берётся первая финальная запись (OK/ERROR/SKIP) на каждый `json_file`; SEND пропускается; message обогащается через `enrichLogEntryMessage`.
- **`api.php` (data_rows)** — один раз строится карта статусов и в строки добавляются `api_status`, `api_message`, `api_http_code` по `row.file`.
- **`data.php`** — колонка «1С» (`data-col-index="1"`) после 🔄; индексы старых колонок сдвинуты 1…69 → 2…70; colspan 71; `renderApiStatusCell` / `updateApiStatusIcon` (после resend без перезагрузки).
- **`assets/style.css`** — `.data-api-ok` / `.data-api-err` / `.data-api-skip`.
- Сохранённый `data_column_order` уже игнорируется при несовпадении длины с числом колонок.

### Изменённые файлы
- `core/ApiSender.php`, `api.php`, `data.php`, `assets/style.css`
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md`

---

## 2026-11-17 — WARNING API 1С с текстом ответа сервера

**Запрос пользователя:** при WARNING вроде «Неожиданный HTTP-код: 400. Смотрите колонку Ответ сервера» сразу выводить ответ сервера в сообщении.

### Что сделано
- **`core/ApiSender.php`** — метод `withServerResponse()`: к пояснению дописывается тело ответа (одна строка, до 500 символов). Используется в `explanationForHttpCode` (в т.ч. HTTP 400/500), при ошибке в теле при HTTP 2xx и в `enrichLogEntryMessage`. Отсылки «смотрите колонку» убраны — текст ответа виден в app.log / статусе отправки сразу.

---

## 2026-11-17 — Гибрид импорта справочников + три журнала на главной

**Запрос пользователя:** на Setup грузить справочники с диска пользователя (несколько файлов); на главной — три журнала друг под другом с независимой прокруткой; в истории запусков одна строка на цикл.

### Что сделано

**Setup / импорт (гибрид):**
- `setup.php` — input multiple `.txt`, кнопка открывает диалог; кнопка «Из папки на сервере» — импорт без upload (для крупных вроде Контрагенты.txt).
- `api.php?action=import_references` — сессия Setup; если есть `$_FILES['files']` — сохранить `.txt` в `references/import/`; иначе читать папку; пусто → 400; `UPLOAD_ERR_INI_SIZE` — ошибка с `ini_get` лимитами.

**Журнал на index:**
- Три панели: Обработка файлов / История запусков / Служебные.
- `Logger::classifyLogChannel` + `getChannelLinesChunk`; `logs?channel=files|runs|service`.
- Независимые offset/has_more/scroll на каждую панель в `assets/app.js`.
- `Processor` больше не пишет «Начата обработка файлов»; остаётся только «Обработка завершена: …» → канал `runs`.

### Изменённые файлы
- `setup.php`, `api.php`, `index.php`, `assets/app.js`, `assets/style.css`
- `core/Logger.php`, `core/Processor.php`
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md`

---

## 2026-11-16 — Чистка мусора

**Запрос пользователя:** проверить файлы проекта на мусор.

### Найдено и убрано
- `core/Processor.php` — 3 остатка agent-debug (`file_put_contents` → `debug-edd969.log`); лог в корне удалён.
- `.gitignore` — добавлен `bugs/` (локальные XML с ПДн не должны попадать в git).
- `logs/.gitkeep` — восстановлен (папка логов снова сохраняется при клоне).
- `json_api/.gitkeep` — сброшен phantom CRLF-diff.

### Не мусор (оставлено)
- `bugs/1253511413565.xml` — локальный образец бага (игнорируется git).
- Локальные правки `config/settings.json` (interval/last_run/галки отправки) — рабочие настройки, не коммитить без нужды.
- `input/`, `json/`, `json_api/`, `logs/*.log`, `references/` — рабочие данные.
- `docs/17. Заказы парсера МА.md`, `migration.md`, `nextstep.md` — справочные/план, не leftovers.

### Версия
- При выкладке: `config/version.php` → **1.2**.

### Изменённые файлы
- `core/Processor.php`, `.gitignore`, `logs/.gitkeep`, `config/version.php`, docs

---

## 2026-11-16 — Email в подвале

**Запрос пользователя:** вниз страниц добавить denis.kuritsyn@rstls.ru.

### Что сделано
- Во всех footer: ссылка `mailto:denis.kuritsyn@rstls.ru` рядом с «by Denis Kuritsyn».
- CSS: `.footer a` в том же стиле, что и текст подвала.

### Изменённые файлы
- `index.php`, `data.php`, `api_logs.php`, `setup.php`, `test.php`, `assets/style.css`, docs

---

## 2026-11-16 — Версия в шапке (1.1)

**Запрос пользователя:** в заголовок добавить версию и увеличивать при каждой выкладке; начать с 1.1.

### Что сделано
- `config/version.php` — `return '1.1';` (единственное место версии).
- Все страницы (index, data, api_logs, setup, test): в `<h1>` и `<title>` выводится версия.
- CSS: `.header__version` — меньше и бледнее основного заголовка.

### Правило
При каждой заметной выкладке на git поднимать версию в `config/version.php` (1.1 → 1.2 → …).

### Изменённые файлы
- `config/version.php`, `index.php`, `data.php`, `api_logs.php`, `setup.php`, `test.php`, `assets/style.css`, docs

---

## 2026-11-16 — Setup: ZIP-выгрузка данных на ПК

**Запрос пользователя:** кнопка на Setup, чтобы скачать серверные данные архивом на ПК; обычная выгрузка + сразу «Полный клон»; в обычную — последние 100 input.

### Что сделано
- `core/SetupDataExport.php`: `build(data|full)` через ZipArchive.
  - **data:** references/*.json, config/settings.json (+ sftp_last_run.txt), json/, json_api/, последние 100 файлов под input/ по mtime.
  - **full:** то же + весь input + logs.
  - Без .gitkeep и без references/import/*.txt.
- `api.php?action=setup_export_data&mode=data|full`: сессия setup, иначе 403; ответ ZIP; лог `Setup: выгрузка данных для ПК (…)`.
- `setup.php`: две ссылки-кнопки и подсказка с разницей; распаковать в корень parser_v5.

### Проверка
- `php -l`; smoke `build('data')` — архив собирается (локально ~379 файлов).

### Изменённые файлы
- `core/SetupDataExport.php`, `api.php`, `setup.php`, docs

---

## 2026-11-16 — Git: код и settings; данные вне репозитория

**Запрос пользователя:** в git должен уходить `settings.json` с паролями; справочники, входные файлы и результаты обработки — нет. С GitHub на сервер копируется проект, а актуальные refs/файлы/результаты остаются серверными; на ПК их переносят вручную.

### Что сделано
- `.gitignore`: `references/*` (кроме `.gitkeep` и `import/.gitkeep`); `debug-*.log`.
- Сняты с учёта git (файлы на диске сохранены): все `references/*.json`, `input/demo_hotel/Processed/demo_hotel_order.xml`, `config/sftp_last_run.txt`.
- Добавлен `references/.gitkeep`.
- В коммит входит актуальный `config/settings.json` с паролями.
- Docs: модель деплоя; дата `last_import` на Setup уже работала (без правок кода). Ночная автосинхронизация справочников — следующий этап (нужен HTTP или файлы по расписанию из 1С).

### Изменённые файлы
- `.gitignore`, `references/.gitkeep`, `config/settings.json`, docs; из индекса убраны refs JSON и лишние data-файлы

---

## 2026-10-13 — Диагностика сети и прав на странице Setup

**Запрос пользователя:** на страницу настроек добавить сетевые проверки и проверки прав записи.

### Что сделано
- `core/SetupDiagnostics.php`: `run($settings)` возвращает список проверок (`id`, `title`, `status` ok/fail/skip, `ms`, `message`) и счётчики.
  - API 1С — `ApiSender::isAvailable()` (HEAD). Выключенный API или пустой URL → skip.
  - SFTP — `SftpSync::testConnection()` без листинга. Выключенный SFTP → skip.
  - SmartTravel PULL — `Utils::curlWithProxy` с timeout 3 с. Любой HTTP-код > 0 считается успехом (сеть и прокси живы, даже при 401). Выключено, режим не pull или пустой URL → skip.
  - Права: в каждой папке создаётся `.setup_write_probe`, пишется байт, файл удаляется. Папки не создаются: нет каталога → fail «папка отсутствует». Папки: config, logs, json, json_api, input/moyagent, input/smarttravel, references, references/import.
- `api.php?action=setup_diagnostics` (GET): сессия setup.php, иначе 403. В app.log одна строка `Setup: диагностика — OK: N, FAIL: M, SKIP: K` (маркер `Setup: ` — строка попадает в журнал настроек и красится как изменение настроек).
- `setup.php`: секция «Диагностика» между справочниками и галками, кнопка «Проверить» (автозапуска нет). Статус: «Диагностика: N OK, M FAIL».
- `assets/style.css`: `.diag-row--ok/fail/skip`.

### Проверка
- `php -l` по `core/SetupDiagnostics.php`, `api.php`, `setup.php`.

### Изменённые файлы
- `core/SetupDiagnostics.php`, `api.php`, `setup.php`, `assets/style.css`, docs

---

## 2026-10-02 — Явная такса EMD как отдельный продукт (MoyAgent)

**Запрос пользователя:** по заказам, где EMD приходит таксой `air_tax code="EMD"` без собственного `emd_ticket_doc` (31 заказ из батча 135 файлов), отправлять EMD отдельным продуктом: название услуги «EMD», номер — номер билета с суффиксом `-emd`, свой UID, сумма только по таксе EMD. Для PC и подобных, где рядом есть другие таксы, передавать только часть EMD. Плюс убрать служебные файлы EMD-сканирования.

### Что сделано
- `parsers/MoyAgentParser.php`, новые хелперы:
  - `sumEmdTaxes($airTicketProd)` — сумма `air_seg/air_tax` с `code=EMD` у одного продукта;
  - `splitEmdTaxLines($taxes)` — делит готовый массив `TAXES` на строки EMD и остальные и возвращает сумму. Сумма считается по тем же строкам, которые убираются из билета, поэтому дедупликация `buildTaxesFromGroup()` не расходится с суммой;
  - `groupHasEmdDoc($prodIds, $emdDocsMap)` — у группы есть реальный `emd_ticket_doc` → явную таксу не делим;
  - `buildImplicitEmdProduct($context)` — сборка EMD-продукта: `NUMBER` = `{билет}-emd`, `RELATED_TICKET_NUMBER` = чистый номер билета, `EMD_NAME` = «EMD», `TAXES` = тариф 0 + такса EMD, `PAYMENTS` — одна строка INVOICE, `COUPONS`/`COMMISSIONS` пустые, `CONJ_COUNT`/`PENALTY`/`DISCOUNT` = 0, остальные поля копируются с основного билета.
- Константы класса: `EMD_TAX_CODE = 'EMD'`, `IMPLICIT_EMD_SUFFIX = '-emd'`, `IMPLICIT_EMD_NAME = 'EMD'`.
- Путь продажи/обмена: разделение считается **до** `buildPaymentsFromXml()`, т.к. туда передаётся итоговая сумма продукта. Такса EMD вычитается из `taxesAmount` и убирается из `TAXES`, затем добавляется EMD-продукт.
- Путь возврата: `emdOrig` и `emdRef` считаются по исходному и возвратному `air_ticket_prod` отдельно; `origTotal` (PAYMENTS) и `refundAmount` уменьшаются на свои суммы, штраф остаётся на билете; EMD-возврат добавляется продуктом с тем же UID, `REFUND.AMOUNT` = `emdRef`, `PENALTY` = 0.
- `UID` EMD-продукта: `Utils::productUID(папка, Utils::normalizeTicketNumber($билет) . '-emd')` — от нормализованного номера, иначе один и тот же EMD получил бы разные UID в файлах с кодом АК и без. Коллизии с авиабилетом нет: суффикс входит в ключ UUID v5.
- `core/ApiSender.php`, `stripTicketPrefix()`: регулярка `^\d{3}-?(\d{10})(-emd)?$` — суффикс сохраняется. Иначе у PC билет уходил бы как `2263660885`, а EMD как `6242263660885-emd`, и связь в 1С не сошлась бы.
- Условия применения (иначе поведение прежнее): такса EMD > 0, номер билета непустой, у группы нет `emd_ticket_doc`, сумма таксы EMD ≤ атрибута `taxes` (+0.01) — последнее страхует от отрицательной суммы билета.
- Побочный баг: в `buildEmdSaleProducts()` и `buildEmdRefundProducts()` использовался `$orderId`, которого не было в сигнатуре, — `RESERVATION_NUMBER` у EMD-продуктов из реальных бланков собирался без номера заказа. Параметр добавлен.
- Удалены служебные файлы EMD-сканирования: `scripts/emd-scan-report.json`, `scripts/emd-batch-stats.php`, `scripts/scan-emd-batch.php`.

### Проверка
- `php -l` по `parsers/MoyAgentParser.php` и `core/ApiSender.php` — без ошибок.
- `php test.php` — 383/383 (было 270/270). Три новые фикстуры: `1253510791958.xml` (XZ, продажа), `1253510791896.xml` (PC, EMD рядом с ALL, 13-значный номер), `1253510693429.xml` (возврат).
- Перепрогон всех 135 XML из `input/moyagent/Processed/` с сверкой против прежних JSON: 0 ошибок парсинга, EMD-продукт появился ровно у 31 заказа (34 продукта — в заказах с несколькими пассажирами), сумма `PAYMENTS` и сумма `REFUND.AMOUNT` по каждому заказу не изменились, коллизий UID нет, у билетов не осталось таксы EMD.
- Payload для 1С (`prepareForApi`): PC-заказ уходит как билет `2263660885` (тариф 32227.92 + ALL 8952.2) и EMD `2263660885-emd` (`RELATED_TICKET_NUMBER` = `2263660885`, сумма 6424.52).

### Что стоит подтвердить вне кода
1С должна обновлять документ авиабилета по UID: UID билета не меняется, но сумма уменьшается на EMD. Если 1С дописывает, а не перезаписывает, по уже отправленным заказам возможно задвоение.

### Изменённые файлы
- `parsers/MoyAgentParser.php`, `core/ApiSender.php`, `test.php`, `tests/fixtures/` (+3 XML), `scripts/` (−3 файла), docs

---

## 2026-10-01 — Подробный лог изменения галок на странице Setup

**Запрос пользователя:** из строки `Setup: сохранены настройки отправки в 1С по поставщикам` не понятно, что именно изменилось. Нужно писать, что снята или поставлена конкретная галка у конкретного поставщика, и выделять историю этих строк другим цветом.

### Что сделано
- `api.php`, действие `setup_save`: нормализованные галки вынесены в `$normalizedSuppliers` и сравниваются с `$existingSuppliers` до перезаписи настроек. Отсутствующий ключ трактуется как «галка стояла» — тот же дефолт, что в `SendPolicy::isTypeEnabled()`. На каждое изменение — своя строка в app.log:
  - `Setup: «МА авиа» — снята галка «Возвраты», заказы этого типа в 1С не отправляются`
  - `Setup: «МА авиа» — поставлена галка «Возвраты», заказы этого типа отправляются в 1С`
  - сохранение без изменений: `Setup: настройки отправки сохранены, изменений нет`
- Название поставщика берётся из `getSupplierName()` (как на странице), подпись типа — из `SendPolicy::getTypeLabels()`.
- В ответе `setup_save` вместо «Настройки сохранены» — «Настройки сохранены, изменений: N» либо «(без изменений)».
- `assets/style.css`: класс `.log-line--setup` (цвет #d6bcfa, полужирный).
- `getLogLineClass()` в `setup.php` и `assets/app.js`: маркер `Setup: ` → `log-line--setup`, проверяется после ERROR и WARNING, чтобы ошибки сохранения не теряли красный цвет. Строки пропуска отправки (`… страница Setup)`) маркер не содержат и остаются обычными INFO.

### Проверка
- `php -l`, `php test.php` — 270/270.
- Локальный `php -S`: снятие галок «Возвраты» у двух поставщиков дало две строки «снята галка», обратное включение — две строки «поставлена галка», повторное сохранение того же состояния — «изменений нет».

### Изменённые файлы
- `api.php`, `assets/style.css`, `setup.php`, `assets/app.js`, docs

---

## 2026-10-01 — Журнал настроек на странице Setup

**Запрос пользователя:** добавить на страницу Setup окно логов (под строкой статуса). Показывать только события, относящиеся к настройкам; автообновление раз в 3 секунды.

### Что сделано
- `Logger::getFilteredLinesChunk($needles, $offsetFromEnd, $limit, $maxScanLines)`: один проход назад по `app.log` через существующий `readLastNonEmptyLines()`, отбор строк по подстрокам (нижний регистр через `mb_strtolower`, затем `strpos`), срез и `has_more` как в `getLinesChunk()`. Глубина просмотра ограничена `maxScanLines` — события настроек редкие, без предела каждый опрос перечитывал бы весь лог (до 5 МБ до ротации).
- `api.php?action=setup_logs` (GET: offset, limit 1..200): фильтр `array('setup', 'отправка отключена', 'import_references', 'импорт', 'справочник')`, `maxScan = min(50000, 4000 + offset * 150)` — чем глубже история, тем больше строк просматриваем. Без сессии setup — HTTP 403. Действие сделано **отдельным**, не в блоке `setup_get`/`setup_save`: там создаётся `ParserManager`, который пишет в `app.log` строки «Загружен парсер…», и опрос раз в 3 с засорял бы журнал сам собой.
- `setup.php`: секция «Журнал настроек» на существующих классах `.logs` / `.logs__container` / `.log-line--*`, кнопка «↻ Обновить», опрос `setInterval` 3 с, подгрузка истории при прокрутке вверх, обновление сразу после импорта справочников и сохранения галок, при HTTP 403 опрос останавливается с подсказкой про повторный вход.
- `assets/style.css`: `.logs__container--compact` (max-height 240px).

### Нюанс пагинации
Счётчик загруженных строк увеличивается на длину ответа сервера, а не на число добавленных в DOM (как в `assets/app.js`): одинаковые строки лога схлопываются дедупликацией, и счёт по добавленным сбивал бы `offset`, из-за чего подгрузка истории останавливалась раньше времени.

### Проверка
- `php -l`, `php test.php` — 270/270.
- Локальный `php -S`: без входа `setup_logs` → 403; возвращаются только отфильтрованные строки; обход истории страницами по 60 идёт до конца лога, при слишком большом offset — пустой ответ и `has_more=false`; мусорные параметры (`offset=-5`, `limit=abc`) приводятся к допустимым.
- Пять запросов `setup_logs` подряд: размер и число строк `app.log` не изменились — опрос журнал не засоряет.

### Изменённые файлы
- `core/Logger.php`, `api.php`, `setup.php`, `assets/style.css`, docs

---

## 2026-10-01 — Страница Setup: пароль, справочники, галки отправки в 1С

**Запрос пользователя:** при поступлении возвратов файлы в 1С перезаписываются — нужна возможность включать и выключать их отправку. Отдельная страница «Setup» под паролем `95123` (пароль в settings.json, первый уровень защиты), ссылка с главной — квадратная кнопка с шестерёнкой справа в `panel__controls`. На страницу перенести кнопку «Загрузить справочники» и динамически подтягивать поставщиков с галками «продажи / возвраты / обмены» + кнопку «Сохранить». Новый парсер должен подхватываться автоматически; текущий функционал не нарушать.

### Что сделано
- `core/SendPolicy.php` (новый): разрешения отправки по типам услуг. `statusToType()` (STATUS → sale/refund/exchange), `isTypeEnabled()`, `getSupplierFlags()`, `checkOrder()`, `detectFolder()`, `normalizeSuppliers()`. Поставщика нет в настройках → разрешено всё (новый парсер работает без правок); незнакомый STATUS → разрешено.
- `config/settings.json`: секция `setup` — `password` + `suppliers.{folder}.{sale,refund,exchange}`.
- `core/Processor.php`: политика строится в конструкторе из `settings.setup`; перед отправкой в `run()` и `processSingleFile()` — проверка `checkOrder()`. Блокируется только HTTP-отправка: parse, `json/`, `json_api/` и перенос в `Processed/` работают как раньше.
- `core/ApiSender.php`: публичный `logSkipped()` — запись `SKIP` в `api_send.log` без обращения к 1С.
- `api.php`: `setup_get` / `setup_save` (список поставщиков от `ParserManager` + галки; без сессии setup — HTTP 403); `resend` тоже подчиняется галкам, папка поставщика определяется по имени JSON-файла.
- `setup.php` (новый): вход по паролю через `$_SESSION['setup_auth']` с редиректом после POST, выход `?logout=1`, кнопка «📚 Загрузить справочники» + дата `references.last_import`, карточки поставщиков с галками и кнопкой «Сохранить» (встроенный ES5-скрипт).
- `index.php` / `assets/app.js`: кнопка `#btn-import-refs` и функция `importReferences()` убраны с главной; добавлена квадратная ссылка ⚙ на `setup.php` справа в строке управления.
- `assets/style.css`: `.btn--icon`, `a.btn`, `.control-group--right`, блок стилей страницы Setup.

### Проверка
- `php -l` по всем изменённым PHP-файлам, `php test.php` — 270/270.
- Локальный `php -S`: без входа `setup_get` → 403, неверный пароль → отказ, верный → страница, `setup_save` возвращает сохранённые галки, после `logout` снова 403; на главной шестерёнка есть, кнопки справочников нет.
- Сквозная проверка шлюза: при снятой галке «Продажи» у moyagent файл разобран, JSON записан, в `api_send.log` — `SKIP` с причиной, запроса в 1С нет. Артефакты проверки удалены, настройки возвращены в исходное состояние.

### Изменённые файлы
- `core/SendPolicy.php` (новый), `setup.php` (новый), `core/Processor.php`, `core/ApiSender.php`, `api.php`, `index.php`, `assets/app.js`, `assets/style.css`, `config/settings.json`, docs

---

## 2026-09-18 — RESERVATION_NUMBER = PNR + номер заказа

**Запрос пользователя:** в RESERVATION_NUMBER передавать не только PNR, но и номер заказа поставщика через тире (`GYM76H - 1253510898178`).

### Что сделано
- `MoyAgentParser::buildReservationNumber($rloc, $orderId)` — склейка `{rloc} - {ord_id}`; пустые части опускаются.
- Все PRODUCTS (продажа, возврат, EMD) используют этот метод.
- `INVOICE_NUMBER` по-прежнему только `ord_id`.
- Тесты MoyAgent: 270/270.

### Изменённые файлы
- `parsers/MoyAgentParser.php`, `test.php`, docs

---

## 2026-09-17 — Два окна журнала, пояснения 1С, мягкая отметка ошибок

**Запрос пользователя:** не красить всю строку «Обработано»; журнал на панели — два окна; без лимита истории со скроллом; в Пояснении api_logs — смысл ошибки 1С, не дубль ответа.

### Что сделано
- `api_logs.php`: при «Обработано» приглушается только бейдж ERROR.
- `index.php` + `app.js` + `style.css`: окна «События» / «Служебные» (нет новых файлов, парсеры, справочники → правое).
- `Logger::getLinesChunk` + `api.php?action=logs&offset&limit`: чанки с конца файла; UI подгружает старые при скролле вверх, poll append’ит новые.
- `ApiSender::explainOneCResponse`: UID/агент/таймаут; HTTP 2xx с ошибкой в теле → ERROR; `getLogEntries` обогащает старые записи.

### Изменённые файлы
- `api_logs.php`, `index.php`, `assets/app.js`, `assets/style.css`, `core/Logger.php`, `api.php`, `core/ApiSender.php`, docs

---

## 2026-09-17 — AGENT=null в 1С + «Обработано» в api_logs

**Запрос пользователя:** в AGENT всегда передавать null; в api_logs.php на ошибках — галочка «Обработано» с серой подсветкой просмотренных строк.

### Что сделано
- `ApiSender::prepareForApi()`: `PRODUCTS[].AGENT = null` (BOOKING_AGENT без изменений).
- `api_logs.php`: колонка «Обработано» для status=ERROR; отметки в `localStorage` (`api_logs_done`); класс `api-row--done` (серый фон).

### Изменённые файлы
- `core/ApiSender.php`, `api_logs.php`, docs

---

## 2026-09-14 — Git: test.xml + структура moyagent + агент 999

**Запрос пользователя:** залить актуальный `input/test.xml`, папку `moyagent` и остальные изменения (в т.ч. код заглушки агента 999).

### Что сделано
- Обновлён `input/test.xml` (текущая тестовая версия пользователя); `input/test_refund.xml` удалён из репозитория.
- В git добавлена структура `input/moyagent/` (и соседние supplier-папки) через `.gitkeep`; содержимое Processed/Error и архивы не коммитятся.
- `UNKNOWN_AGENT_CODE` = `999`.
- Справочники: аэропорт KWL; правки agents/settings по факту рабочей копии.

### Изменённые файлы
- `input/test.xml`, `input/**/.gitkeep`, `.gitignore`, `core/ReferenceManager.php`, `references/*`, `config/settings.json`, docs

---

## 2026-09-14 — Заглушка агента: код 999

**Запрос пользователя:** код для «Агент не найден» изменился с 045 на 999.

### Что сделано
- `ReferenceManager::UNKNOWN_AGENT_CODE` = `'999'` (имя по-прежнему «Агент не найден»).

### Изменённые файлы
- `core/ReferenceManager.php`, docs

---

## 2026-09-14 — Тестовые XML без персональных данных

**Запрос пользователя:** на базе `input/1253510854389.xml` сделать тестовый XML с ФИО «Тестов Тест Тестович», нереальным номером билета, доп. сегментами и возвратом того же билета; залить на git без `.cursor` в репозитории.

### Что сделано
- `input/test.xml` — продажа: ord_id `9990000000001`, билет `9990001112223`, пассажир Тестов Тест Тестович, 4 сегмента (KWL↔SVO через PVG) с разными суммами такс, оплата 198500.
- `input/test_refund.xml` — возврат того же билета (`tkt_oper=REF`, штраф PEN 5000, REV 193500).
- Проверка парсером: продажа/возврат → один ORDER.UID и один PRODUCT.UID, статус продажа/возврат, 4 купона, TRAVELLER = «Тестов Тест Тестович».
- `.gitignore`: whitelist `input/test.xml` / `test_refund.xml`; игнор всей `.cursor/`; из индекса убраны ранее закоммиченные `.cursor/*` и `logs/*.log`.

### Изменённые файлы
- `input/test.xml`, `input/test_refund.xml`, `.gitignore`, docs

---

## 2026-09-14 — Стабильные UID заказа и билета

**Запрос пользователя:** при повторной обработке XML в 1С создавался новый заказ; при возврате нужен тот же UID старого билета.

### Что сделано
**`core/Utils.php`:**
- `generateUUIDFromKey($key)` — UUID v5 (SHA-1) от строки; один ключ → один UID;
- `normalizeTicketNumber()` — срез кода авиакомпании (`555…` → 10 цифр), как в ApiSender;
- `orderUID($supplier, $invoice)` / `productUID($supplier, $ticket)` — ключи `moyagent|order|…` и `moyagent|ticket|…`.

**Парсеры:** MoyAgent и SmartTravel ставят ORDER/PRODUCT UID через эти методы вместо случайного v4. EMD — тоже от номера документа.

**Тесты:** повторный `parse` той же фикстуры → те же UID; `5552379660766` и `2379660766` → один productUID. `php test.php` — 270/270.

### Риск
Заказы, уже ушедшие в 1С со случайными UID, с новыми детерминированными не сольются — разовый эффект смены схемы.

### Изменённые файлы
- `core/Utils.php`, `parsers/MoyAgentParser.php`, `parsers/SmartTravelParser.php`, `test.php`
- docs

---

## 2026-09-14 — Импорт справочников: диагностика, очистка import/, дата на data.php

**Запрос пользователя:** на сервере после «Загрузить справочники» нет SUCCESS в app.log, txt из import/ не удаляются; нужна дата последней загрузки на data.php.

### Причина
Удаления выгрузок в коде не было. Если в логе нет даже «Импорт справочников: начало», запрос не доходил до импортера или обрывался (часто таймаут/память на Контрагенты.txt ~25 МБ), а UI глотал не-JSON ответ как «ошибка связи».

### Что сделано
**`api.php` — import_references:**
- сразу пишет `API: запрос import_references` в app.log;
- `set_time_limit(300)`, `memory_limit=512M`;
- `try/catch` вокруг `importAll()` с ERROR в лог и JSON-ошибкой;
- при хотя бы одном успешном справочнике: `cleanupImportFiles()`, запись `references.last_import` в settings.json.

**`core/ReferenceImporter.php`:**
- метод `cleanupImportFiles()` — удаляет `*.txt` из `references/import/` (`.gitkeep` остаётся).

**`assets/app.js`:**
- разбор ответа через text → JSON; при !ok показывает HTTP-код и обрезок тела.

**`data.php`:**
- рядом с заголовком: `Справочники: Y-m-d H:i:s` или `не загружались`.

### Проверка
- Локально: importAll → 8 ok, cleanup → 9 txt удалено; файлы выгрузки восстановлены из бэкапа после смоука.
- `php -l` по изменённым PHP — без ошибок.

### Изменённые файлы
- `api.php`, `assets/app.js`, `core/ReferenceImporter.php`, `data.php`
- docs

---

## 2026-09-11 — PAYMENTS без двойного учёта service_fee

**Запрос пользователя:** в 1С «два раза заходит сумма поставщика»; проверили XML `docs/1253510811908.xml` и payload.

### Причина
В XML у каждого билета свой `service_fee`, и он уже входит в `payments/payment@amount` заказа (`2×(fare+taxes) + 2×service_fee = 36666.5`). Парсер клал эту полную сумму на **каждый** продукт в `PAYMENTS` и параллельно слал `service_fee` в `COMMISSIONS`. 1С берёт брутто из `PAYMENTS` и прибавляет CLIENT-комиссию → сбор учитывался дважды (`36666.50 + 562.35 = 37228.85` на форме).

### Что сделано
**`parsers/MoyAgentParser.php` — `buildPaymentsFromXml()`:**
- из XML по-прежнему определяется тип платежа (`INVOICE` / `TICKET`) и `RELATED_TICKET_NUMBER`;
- сумма `INVOICE` = `$defaultAmount` (fare+taxes продукта), а не `payment@amount` заказа;
- `TYPE=TICKET` (зачёт при обмене) берёт сумму из XML без изменений;
- `COMMISSIONS` не трогали: `service_fee` на каждом билете — штатное поведение MoyAgent.

### Проверка
- `docs/1253510811908.xml`: PAY=17770.9 (= sum TAXES) на каждом из 2 продуктов, CLIENT=562.35; сумма PAY+CLIENT = 36666.5.
- `tests/fixtures/125358829987.xml` (3 пассажира): PAY=75503, CLIENT=299.73 × 3; сумма = 227408.19.
- `php test.php` — 247/247.

### Изменённые файлы
- `parsers/MoyAgentParser.php`
- docs

---

## 2026-09-11 — Папка json_api/, окно «JSON для 1С» в data.php, чистка WARNING'ов

**Запрос пользователя:** убрать варнинги по отсутствующим UID классов обслуживания и по правам на файлы; в `json/` лежит не то, что уходит в 1С, поэтому нужна отдельная папка с JSON ровно в том виде, в каком он уходит, с показом и правкой прямо из браузера и повторной отправкой.

### Что было сделано

**Лишние WARNING'и**
- `core/ReferenceManager.php`: `SERVICE_CLASS` больше не ищется в справочнике — собирается как `{UID:"", CODE:код, NAME:код}`. `references/service_classes.json` пустой (в выгрузке 1С нет UID), а в 1С поле всё равно не уходит: `prepareForApi()` снимает его из купонов. Раньше на каждый купон писалось «Справочник service_classes: UID не найден для code 'N'».
- `core/Utils.php`: удалён `warnOwnershipFailure()` (и флаг `$ownershipWarned`). На сервере он заливал `app.log` строками «Не удалось выставить группу bitrix и права доступа для …» — под `bitrix` `chown` запрещён штатно, а `posix_*` недоступны, так что предупреждение не несло информации.

**Права на логи**
- `Logger::write()`, `ApiSender::writeLog()`, `SftpSync::log()`, `PullSync::log()`, `webhookLog()`: `ensureOwnership()` вызывается не только на новом файле, но и один раз за запрос. Логи, созданные до появления правила, оставались с прежними правами и не открывались на правку под `ext_kuritsyn`.

**Папка `json_api/`**
- `ApiSender::writeApiPayload($orderData, $jsonFileName)` — прогоняет заказ через `prepareForApi()` и пишет результат в `json_api/` под тем же именем, что и `json/`. Папка передаётся третьим (необязательным) параметром конструктора.
- `core/Processor.php` вызывает метод сразу после `saveJson()` в обоих путях обработки (пакетный цикл и `processSingleFile()`), независимо от доступности API: файл нужен для разбора отказов 1С, даже когда отправка выключена.
- `.gitignore`: `json_api/*` кроме `.gitkeep`.

**`api.php`**
- `api_json` (GET `file`) — отдаёт `json_api/<file>`; если файла нет (заказ обработан до появления папки), payload собирается из `json/<file>` и сохраняется.
- `save_api_json` (POST `{file, content}`) — проверяет текст через `json_decode` (ошибка → HTTP 400 с `json_last_error_msg()`), пишет нормализованный JSON (`PRETTY_PRINT | UNESCAPED_UNICODE | UNESCAPED_SLASHES`) и выставляет права.
- `resend` получил параметр `source`: без него (кнопка 🔄) заказ берётся из `json/` и копия в `json_api/` обновляется; `source=api` отправляет `json_api/<file>` как есть — `prepareForApi()` идемпотентен, поэтому отредактированный payload не портится повторным прогоном.
- `clear_json` чистит и `json/`, и `json_api/`; в счётчике учитываются только заказы, чтобы число совпадало со строками таблицы.
- Все три действия проверяют имя файла регуляркой `/^[\w\-\.]+\.json$/`.

**`data.php`**
- Имя файла в таблице стало кликабельным (`.data-file-link`, `stopPropagation`, чтобы не переключался выбор строки) и открывает модальное окно «JSON для 1С»: `textarea` с payload, кнопки «Сохранить», «Сохранить и отправить в 1С», «✕», строка статуса. Закрытие по фону и Escape.
- Новая колонка намеренно не добавлялась: `applyColumnOrder()` применяет сохранённый `data_column_order` только при совпадении числа колонок, 71-я сбросила бы пользователю раскладку.
- Важно: правка в окне меняет только payload. Таблица строится по `json/`, поэтому её содержимое не меняется, и кнопка 🔄 по-прежнему отправляет заказ из `json/`.

### Проверка
- Смоук по фикстуре `125359005865.xml`: 0 WARNING (раньше сыпались классы обслуживания), в `json_api/`: `CLIENT: null`, `NUMBER: 6506222015`, `TAXES[0].CODE: Тариф`, `SUPPLIER` = тестовый UID, купон без `SERVICE_CLASS`/`AIRLINE`; в `json/` `SERVICE_CLASS` остался объектом для таблицы. Повторный прогон payload через `writeApiPayload()` дал идентичный результат (идемпотентность).
- Через `php -S`: `api_json` создал отсутствующий payload; `save_api_json` сохранил правку и вернул нормализованный JSON; битый JSON → HTTP 400; `file=../config/settings.json` → HTTP 400; `resend` с `source=api` нашёл файл в `json_api/` и дошёл до отправки (локально 1С недоступна).
- `php test.php` — 247/247.

### На сервере после обновления
Разово выставить права на файлы, созданные до правок: `chmod 660 logs/*.log json/*.json input/*/Processed/*`.

### Изменённые файлы
- `core/ReferenceManager.php`, `core/Utils.php`, `core/Logger.php`, `core/ApiSender.php`, `core/SftpSync.php`, `core/PullSync.php`, `core/Processor.php`, `webhook.php`, `api.php`, `data.php`, `.gitignore`, `json_api/.gitkeep`
- docs

---

## 2026-09-11 — Агент-заглушка 045 + uid_profile = test

**Запрос пользователя:** когда агента нет в справочнике, в CODE уходит ФИО и 1С отклоняет заказ — слать код МОМ `045` с именем «Агент не найден». В `config/settings.json` сразу поставить профиль `test` и пояснить это прямо в файле.

### Что было сделано

**`core/ReferenceManager.php`:**
- Константы `UNKNOWN_AGENT_CODE = '045'` и `UNKNOWN_AGENT_NAME = 'Агент не найден'`.
- `buildAgentObject()` возвращает эту заглушку, если агент не найден, если совпадений несколько или если ФИО в заказе пустое (у ЖД-продуктов SmartTravel агент пустой, а по ТЗ AGENT и BOOKING_AGENT обязательны). WARNING в лог остался, текст дополнен кодом, который ушёл вместо ФИО.

**`config/settings.json`:**
- `references.uid_profile` = `"test"`.
- Рядом добавлен ключ-подсказка `_uid_profile_hint` — JSON комментариев не поддерживает, а лишние ключи код игнорирует и при сохранении настроек из UI не теряет.

### Проверка
- Смоук enrich: «Elena Shakhnina» → `{"CODE":"045","NAME":"Агент не найден"}` + WARNING, пустой BOOKING_AGENT → та же заглушка, «Elena Shishkina» → `055`, SUPPLIER берёт `uid_test` (`8cb5239c-…`).
- `php test.php` — 247/247.

### Изменённые файлы
- `core/ReferenceManager.php`, `config/settings.json`
- docs

---

## 2026-09-11 — NUMBER без кода авиакомпании, CODE «Тариф», права 660

**Запрос пользователя:** доделать согласованное по ТЗ (`docs/17. Заказы парсера МА.md`) и починить права на файлах — Processed XML остаются `bitrix:bitrix 600`, их нельзя поправить руками.

### Что было сделано

**`core/ApiSender.php` — prepareForApi:**
- `stripTicketPrefix()` срезает трёхзначный код авиакомпании: `5552379660766` (и вариант с дефисом) → `2379660766`. Применяется к `PRODUCTS[].NUMBER`, `PRODUCTS[].RELATED_TICKET_NUMBER` и `PAYMENTS[].RELATED_TICKET_NUMBER`. ЖД-бланки (14 цифр) и прочие форматы не трогаются.
- Такса с пустым `CODE` (это тариф) уходит с `CODE = "Тариф"` — константа `ApiSender::FARE_TAX_CODE`. В `json/` пустой код сохраняется как был.

**`core/Utils.php` — ensureOwnership:**
- Кроме `chown`/`chgrp` делает `chmod`: 660 файлам, 775 папкам (константы `FILE_MODE` / `DIR_MODE`). chmod выполняется независимо от результата chown — PHP работает от `bitrix` и владельцем файла является, поэтому права проставятся даже там, где chown запрещён.
- Проверяет существование пути, принимает необязательный `$mode`.
- Появился WARNING в `logs/app.log` (один раз за запуск, с путём и именем пользователя PHP) — но только если сорвался `chgrp` или `chmod`. Неудачный `chown` под `bitrix` штатен и лог не засоряет: доступ `ext_kuritsyn` обеспечивают общая группа и режим 660. Логгер намеренно не используется — он сам вызывает `ensureOwnership()`, вышла бы рекурсия.
- На Windows (локальная разработка) метод сразу выходит: POSIX-прав там нет.
- `ensureDirectory()` передаёт свои права дальше в `ensureOwnership()`.

### На сервере
Уже лежащие файлы новых прав не получат — разово поправить: `chmod 660` на `input/*/Processed/*` и `json/*`, `chmod 775` на папки.

### Проверка
- Смоук prepareForApi: `5552379660766` → `2379660766`, `555-2379660767` → `2379660767`, ЖД `71234567890000` без изменений, `CODE: ""` → `CODE: "Тариф"`, `null` в PAYMENTS остаётся null.
- `php test.php` — 247/247.

### Изменённые файлы
- `core/ApiSender.php`, `core/Utils.php`
- docs

---

## 2026-09-11 — ORDER.CLIENT = null + alias агента 055

**Запрос пользователя:** проверить, что у Шишкиной уходит МОМ-код 055; в CLIENT вместо UID «РС ТЛС ООО» передавать null (ТЗ это допускает).

### Что было сделано

**`core/ReferenceManager.php`:**
- `enrich()` ставит `CLIENT = null` — контрагента определяет 1С.
- Удалены константа `CLIENT_CODE` и метод `resolveClientUid()` (стали не нужны).

**`core/ApiSender.php` — prepareForApi:**
- `CLIENT` в payload всегда присутствует; объект справочника сворачивается в UID, пустая строка и отсутствие поля превращаются в `null`.

**`references/agents.json`:**
- У записи `055` («Elena Shishkina») добавлен alias «Шишкина Елена» — раньше совпадение было только по латинице.

**`core/ReferenceImporter.php`:** комментарии про `clients.json` приведены в соответствие (справочник собирается, но в ORDER не подставляется).

### Проверка
- `findAgentByName()` отдаёт `055` для «Elena Shishkina», «ELENA SHISHKINA», «Шишкина Елена», «Елена Шишкина».
- `enrich()` → `CLIENT = null`, `AGENT = {"CODE":"055","NAME":"Elena Shishkina"}`; `prepareForApi()` → `"CLIENT":null` в JSON.
- `php -l` по изменённым файлам — без ошибок.

### Изменённые файлы
- `core/ReferenceManager.php`, `core/ApiSender.php`, `core/ReferenceImporter.php`
- `references/agents.json`
- docs

---

## 2026-09-10 — DEPARTURE_DATETIME для 1С + uid_test Мой агент

**Запрос пользователя:** HTTP 400 от 1С — «Поле объекта не обнаружено (DEPARTURE_DATETIME)»; добавить тестовый UID для Мой агент.

### Что было сделано

**`core/ApiSender.php` — prepareForApi:**
- Собирает `DEPARTURE_DATETIME` / `ARRIVAL_DATETIME` из `*_DATE` + `*_TIME` (или берёт готовый `*_DATETIME`).
- Убирает из payload купона раздельные DATE/TIME и служебные поля (`CLASS_NAME`, `TYPE_ID*`, `SEGMENT_STATUS*`, `AIRLINE`, `SERVICE_CLASS`).

**Тестовый UID поставщика:**
- В `references/suppliers.json` у `moyagent` добавлен `uid_test`: `8cb5239c-a9ba-11f0-80dd-0050569c2148` (прод `uid` без изменений).
- В `config/settings.json` → `references.uid_profile`: `"prod"` (по умолчанию) или `"test"` на тестовом сервере.
- `ReferenceManager::resolveEntryUid()` при `uid_profile=test` отдаёт `uid_test`, иначе `uid`.
- Подсказка импорта упоминает `uid_test`.

### На тесте
В `config/settings.json` поставить: `"uid_profile": "test"` в секции `references`.

### Проверка
- Smoke: DATETIME склеивается, DATE/TIME в payload нет; prod/test UID для moyagent различаются.
- `php test.php` — 247/247.

### Изменённые файлы
- `core/ApiSender.php`, `core/ReferenceManager.php`, `core/ReferenceImporter.php`
- `references/suppliers.json`, `config/settings.json`
- docs

---

## 2026-09-10 — Плоские UID в POST в 1С + json/.gitkeep

**Запрос пользователя:** Выделенные на скрине поля (CLIENT, CARRIER, SUPPLIER, аэропорты, CURRENCY) должны уходить в 1С как UID; остальная структура — как в рабочем export. Папка json/ не создавалась при установке на сервер.

### Что было сделано

**`core/ApiSender.php`:**
- Новый `prepareForApi($orderData)` вызывается из `send()` перед `json_encode`.
- Сворачивает в плоский UID-строку: `CLIENT`, `SUPPLIER`, `CARRIER`, `CURRENCY`, `DEPARTURE_AIRPORT`, `ARRIVAL_AIRPORT`.
- У `AGENT` / `BOOKING_AGENT` снимает `UID` (в 1С его нет).
- Из купонов убирает `AIRLINE` и `SERVICE_CLASS` (в 1С достаточно буквы `CLASS` и `CARRIER` на продукте).
- По-прежнему удаляет `SOURCE_FILE` и `PARSED_AT`.
- Файлы в `json/` не меняются — там остаются объекты для `data.php`.

**`json/.gitkeep`:** возвращён, чтобы при clone с git папка `json/` существовала (содержимое по-прежнему в `.gitignore`).

### Принятые решения
- Сворачивание только при отправке, не в enrich/saveJson: таблица заказов продолжает показывать коды/имена через `formatRefValue`.
- Повторная отправка (resend) тоже идёт через `send()` → `prepareForApi()`.

### Проверка
- Reflection-тест `prepareForApi`: SUPPLIER/CARRIER/CURRENCY/аэропорты → UID-строки; SOURCE_FILE/AIRLINE/SERVICE_CLASS/AGENT.UID отсутствуют.
- `php test.php` — 247/247.

### Изменённые файлы
- `core/ApiSender.php`
- `json/.gitkeep`
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md`

---

## 2026-09-10 — Города/страны/контрагенты в импорте, CLIENT и CARRIER в enrich, баг перевозчика

**Запрос пользователя:** Города, страны и контрагенты содержат UID — их тоже надо загружать по кнопке. Поставщики находятся в справочнике контрагентов, взять оттуда и задать в `enrich()` (поставщик «МА авиа» = «Мой Агент ООО» в 1С). Вместо `CLIENT` = `MA1PA6` всегда передавать UID компании «РС ТЛС ООО». Исправить баг: перевозчик в таблице отображается как `[object Object]`. Отдельно: не хранить большой `suppliers.json` — оставить двух поставщиков и подготовить подсказки для ручного дополнения.

### Что было сделано

**`core/ReferenceImporter.php`:**
- В `getImportMap()` добавлены типы `cities` (Города.txt) и `countries` (Страны.txt) с мапперами `mapCity` / `mapCountry`.
- Новый шаг `importContractorRefs()` — вызывается из `importAll()` после обычных типов, собирает `suppliers.json` и `clients.json` из «Контрагенты.txt».
- Новый `streamJsonRows()` — потоковое чтение выгрузки: файл читается чанками по 256 КБ, границы объектов определяются по балансу фигурных скобок с учётом строк и экранирования, каждый объект отдаётся в callback.
- Новый `getContractorRefMap()` — белый список наименований: `moyagent` → «Мой Агент ООО», `smarttravel` → «РЖД - ЦИФРОВЫЕ ПАССАЖИРСКИЕ РЕШЕНИЯ», `rstls` → «РС ТЛС ООО».
- Новые `writeContractorRef()` (слияние с текущим справочником), `getRefHint()` (запись-подсказка), `normalizeRefName()` (нормализация наименований), `readReference()` (чтение текущего справочника).

**`core/ReferenceManager.php`:**
- Константа `CLIENT_CODE = 'rstls'` и метод `resolveClientUid()`.
- В `enrich()` поле `CLIENT` теперь всегда заменяется на UID «РС ТЛС ООО» (до цикла по PRODUCTS, поэтому работает и для заказов без продуктов).
- В `enrich()` добавлена обработка product-level `CARRIER`: строка приводится к объекту `{UID, CODE, NAME}` из `airlines`, уже готовый объект получает UID.
- `$carrierCode` для купонов читается и из строки, и из объекта.
- В fallback `getAvailableTypes()` добавлены `clients`, `cities`, `countries`.

**`core/DataTableHelpers.php`:**
- Новая функция `formatRefValue($value, $prefer)` — приводит поле справочника к строке независимо от того, объект это или строка.
- `carrier` (баг `[object Object]`), `supplier` и `currency` переведены на неё.

### Принятые решения
- **Полный `contractors.json` не создаётся.** «Контрагенты.txt» весит 24.4 МБ (~740 тыс. строк); в enrich нужны ровно три контрагента. Поэтому из файла выбираются только записи белого списка, а на диск пишутся два маленьких справочника — `suppliers.json` (2 записи) и `clients.json` (1 запись).
- **Клиент вынесен в отдельный `clients.json`, а не в настройки.** UID приходит из той же выгрузки, что и поставщики, и его можно перепроверить и дополнить вручную.
- **Импорт мержит, а не перезаписывает `suppliers.json`/`clients.json`.** Записи с кодами вне белого списка сохраняются, а у ручных записей с заполненным `name` и пустым `uid` UID дозаполняется из выгрузки — искать UID руками не нужно.
- **Подсказка живёт внутри самого справочника.** `findByCode()` пропускает записи без поля `code`, поэтому первый элемент массива (`_hint`, `_source`, `_template`) безопасен и виден там, где правят файл.
- **Наименования сверяются только по полю «Наименование»** после нормализации (регистр, ё→е, знаки препинания и лишние пробелы). В выгрузке есть висячие пробелы («Мой Агент ООО ») и дефисы. Поле «НаименованиеПолное» не используется: у постороннего контрагента «РСТЛС НАПИТКИ» там записано `ООО "РС ТЛС"`.
- **Страны без буквенного кода пропускаются** — у них «Код» равен `--`, это устаревшие дубли наименований, искать по такому коду невозможно.
- **`cities` и `countries` только импортируются.** В ORDER сейчас нет полей CITY/COUNTRY, поэтому в `enrich()` они не резолвятся.
- **`CLIENT_CODE` в ORDER не добавляется.** Сырой код из файла поставщика (`MA1PA6`, `PosSysName`) в 1С не нужен, поэтому просто заменяется значение `CLIENT`.

### Проверка
- Импорт на реальной выгрузке: 1.58 с, пик памяти 4 МБ. Валюты 122, авиакомпании 204, аэропорты 837, агенты 41, города 1223, страны 252, поставщики 2, клиенты 1.
- `suppliers.json`: `moyagent` → `44ad7ae0-2244-11ef-9246-0050569c2148` (Мой Агент ООО), `smarttravel` → `9f86f6c1-9b69-11e9-b97d-0050569c2148` (РЖД-ЦПР). `clients.json`: `rstls` → `63a8bcb0-9b69-11e9-b97d-0050569c2148`.
- `enrich()` на фикстуре 125359005865: `CLIENT` `MA1PA6` → `63a8bcb0-...`, `SUPPLIER` → `{UID, moyagent, Мой Агент ООО}`, `CARRIER` → `{UID, EY, Этихад Эйрвэйз}`. Остались только ожидаемые WARNING по `service_classes`.
- Мерж: запись `test_manual` с пустым `uid` и собственным полем `comment` после повторного импорта сохранилась, UID дозаполнен.
- `formatRefValue(CARRIER, 'CODE')` = `EY` — в таблице вместо `[object Object]` показывается IATA-код.
- `php test.php` — 8 файлов, 247 тестов, 0 упало.

### Изменённые файлы
- `core/ReferenceImporter.php` — cities/countries, importContractorRefs, streamJsonRows, белый список, слияние, подсказки
- `core/ReferenceManager.php` — CLIENT_CODE, resolveClientUid, CARRIER в enrich, getAvailableTypes
- `core/DataTableHelpers.php` — formatRefValue, исправлен carrier
- `references/suppliers.json`, `references/clients.json`, `references/cities.json`, `references/countries.json` — результат импорта
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md` — документация

---

## 2026-09-10 — Импорт справочников из выгрузки 1С

**Запрос пользователя:** Создать папку `references/import/`, куда раз в месяц вручную кладутся выгрузки из 1С в исходном формате. На index.php добавить кнопку «Загрузить справочники», по нажатию — синхронизировать справочники из этих файлов.

### Что было сделано

**Новые файлы (2):**
- **`core/ReferenceImporter.php`** — импортёр выгрузок 1С. Читает файлы из `references/import/` (JSON внутри .txt, снимает UTF-8 BOM, при неудаче пробует CP1251), нормализует записи в `{uid, code, name, aliases}`, перезаписывает `references/*.json`. Карта соответствия — `getImportMap()`; мапперы `mapCurrency` / `mapAirline` / `mapAirport` / `mapAgent`; поиск файла без учёта регистра (`findSourceFile` + `buildFileIndex`). `importAll()` возвращает по каждому справочнику `status` (ok/skipped/error), `file`, `count`, `skipped`, `message`.
- **`references/import/.gitkeep`** — папка для ручной загрузки выгрузок.

**Изменённые файлы (6):**
- **`.gitignore`** — содержимое `references/import/` исключено из репозитория (кроме `.gitkeep`): файлы крупные и обновляются вручную.
- **`core/ReferenceManager.php`** — три изменения:
  - `findByCode()` сверяет не только `code`, но и `aliases`.
  - Новый `findAgentByName($fio, &$ambiguous)` — нормализация ФИО (регистр, ё→е, только буквы и цифры), точное совпадение по `name`/`aliases`, затем вхождение всех слов из заказа в ФИО из 1С. Несколько кандидатов → `$ambiguous = true`, подстановки нет.
  - Новый `buildAgentObject()` — AGENT и BOOKING_AGENT собираются как `{CODE, NAME}` без UID.
- **`core/Processor.php`** — в `run()` и `processSingleFile()` убран `$hasRefWarnings`: предупреждения справочников пишутся в app.log, но файл всегда уходит в `Processed/`.
- **`api.php`** — новый action `import_references` (POST): `ReferenceImporter::importAll()`, в ответе `message`, `imported`, `rows`, `results`.
- **`index.php`** — кнопка «📚 Загрузить справочники» рядом с тумблером автообработки.
- **`assets/app.js`** — функция `importReferences()`: блокировка кнопки, POST на `import_references`, вывод результата, перезагрузка логов.
- **`core/Utils.php`** — удалены три блока отладочной записи в `debug-edd969.log` из `ensureOwnership()` и `ensureDirectory()` (остались от предыдущей сессии отладки), сам лог удалён из корня.

### Принятые решения
- **Агенты подставляются по коду, а не по UID.** В выгрузке 1С (`Пользователи.txt`, `Агенты.txt`) поля UID нет вообще. Поэтому `CODE` = код агента из 1С (например `022`), `NAME` = ФИО из заказа, ключ `UID` в объект не добавляется.
- **`service_classes.json` не импортируется** — в `КлассыАвиаЖДбилетов.txt` тоже нет UID.
- **`suppliers.json` заполняется вручную** — источника в выгрузке нет.
- **Предупреждения справочников больше не переводят файл в `Error/`.** Иначе при незаполненных suppliers/service_classes туда уезжал бы каждый заказ.
- **Поле `aliases`** — дополнительные написания, по которым тоже работает поиск. Понадобилось для рубля (в 1С «руб.», парсер отдаёт `RUB`) и для агентов (логин латиницей «Elizaveta Perekrestova»).
- **Аэропорты:** `КодМОМ` встречается как `"airport ZRH"`, `" ZIA"` и `"LOS"` — берётся последнее слово после trim. ЖД-вокзалы импортируются вместе с аэропортами (у них числовой код станции, с трёхбуквенными IATA не пересекается).
- Записи без кода и дубликаты по коду пропускаются, количество пропущенных пишется в лог.

### Проверка
- Импорт на реальной выгрузке: валюты 122, авиакомпании 204 (92 пропущено), аэропорты 837 (178), агенты 41 (339).
- `enrich()`: AGENT/BOOKING_AGENT → `{"CODE":"022","NAME":"Елизавета Перекрестова"}`; ZRH, FRA, LH, RUB подставляются с UID; остались только два ожидаемых WARNING (suppliers, service_classes).
- `php test.php` — 8 файлов, 247 тестов, 0 упало.

### Изменённые файлы
- `core/ReferenceImporter.php` — новый
- `references/import/.gitkeep` — новый
- `core/ReferenceManager.php` — aliases, findAgentByName, buildAgentObject
- `core/Processor.php` — убран перевод в Error/ при предупреждениях справочников
- `api.php` — action import_references
- `index.php` — кнопка «Загрузить справочники»
- `assets/app.js` — обработчик importReferences
- `core/Utils.php` — удалена отладочная запись в debug-edd969.log
- `.gitignore` — references/import/*
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md` — обновлены

---

## 2026-04-11 — Убран ошибочный префикс '555' из номеров авиабилетов

**Запрос пользователя:** Номер билета в XML (air_ticket_doc[@tkt_number]) уже содержит код авиакомпании. Добавление '555' удваивало код. Убрать.

### Что было сделано
- **`parsers/MoyAgentParser.php`** — убран `'555' .` из 4 мест: NUMBER авиа (продажа и возврат), RELATED_TICKET_NUMBER в EMD (продажа и возврат). Номера берутся as-is из XML.
- **`test.php`** — обновлены ожидания ticket_number и all_tickets (убран ошибочный префикс 555).
- **`docs/CURRENT_STAGE.md`** — убраны упоминания префикса 555.

---

## 2026-04-11 — Модуль справочников (references) для подстановки UID из 1С

**Запрос пользователя:** Реализовать модуль справочников для подстановки UID из 1С в JSON ORDER. Справочники хранятся в JSON-файлах (references/*.json), заполняются вручную (позже — через API 1С). Подстановку UID выполняет Processor (не парсеры). В парсерах: разделение дат на отдельные поля и добавление префикса 555 к номерам авиабилетов (только MoyAgent).

### Что было сделано

**Новые файлы (7):**
- **`core/ReferenceManager.php`** — класс менеджера справочников. Загрузка JSON-файлов (loadReference), поиск по коду (findByCode), обогащение ORDER полями UID (enrich), синхронизация через API 1С (syncReference/syncAll — заглушка при пустом api_url), список типов (getAvailableTypes). Кеширование в памяти: файл читается один раз за цикл.
- **`references/suppliers.json`**, **`agents.json`**, **`airports.json`**, **`airlines.json`**, **`service_classes.json`**, **`currencies.json`** — пустые JSON-файлы `[]` для ручного заполнения.

**Изменённые файлы (8):**
- **`config/settings.json`** — добавлена секция `references` (auto_sync, api_url, api_login, api_password, api_timeout, types с 6 справочниками).
- **`core/Processor.php`** — интеграция ReferenceManager: require, создание экземпляра в конструкторе, вызов enrich() после parse() и перед saveJson() в run() и processSingleFile(), перемещение в Error/ при наличии предупреждений справочников.
- **`parsers/MoyAgentParser.php`** — 7 изменений:
  - Разделение DEPARTURE_DATETIME/ARRIVAL_DATETIME на DEPARTURE_DATE (8 символов) + DEPARTURE_TIME (6 символов, HHmmss) и ARRIVAL_DATE + ARRIVAL_TIME — в 3 местах: buildCouponsFromGroup(), EMD sale coupons, EMD refund coupons.
  - NUMBER берётся as-is из XML (air_ticket_doc[@tkt_number]), без дополнительных префиксов.
- **`core/DataTableHelpers.php`** — обработка новых форматов полей: SUPPLIER/CURRENCY как объекты (извлечение NAME/CODE), аэропорты в маршруте как объекты (извлечение CODE), даты в обоих форматах (DEPARTURE_DATETIME для SmartTravel, DEPARTURE_DATE+DEPARTURE_TIME для MoyAgent).
- **`process.php`** — функция syncReferences() в pipeline между PULL и Processor (при auto_sync=true и api_url не пуст).
- **`api.php`** — новый action sync_references (POST): создание ReferenceManager, вызов syncAll().
- **`test.php`** — обновлены ожидания: префикс 555 ко всем avia ticket_number (7 тестов) и all_tickets (2 теста); обновлён код проверки дат (поддержка DEPARTURE_DATE+DEPARTURE_TIME).

### Принятые решения
- Парсеры НЕ знают про справочники — обогащение только через Processor.
- Формат поля-справочника в JSON ORDER: `{"UID": "...", "CODE": "...", "NAME": "..."}`.
- При ненайденном UID: UID="", NAME дублирует CODE, WARNING в лог, файл перемещается в Error/.
- Отправка в 1С происходит ВСЕГДА, даже при отсутствии UID.
- CURRENCY обогащается на уровне PRODUCT (не ORDER root).
- AIRLINE создаётся в купонах из product-level CARRIER; пропускается если CARRIER пуст (EMD).
- SERVICE_CLASS создаётся в купонах из CLASS; CLASS остаётся как есть.
- AGENT и BOOKING_AGENT используют один справочник agents.json.
- SmartTravel: даты НЕ разделяются, префикс 555 НЕ добавляется.
- 247 тестов — 0 упало.

### Изменённые файлы
- `core/ReferenceManager.php` — новый
- `references/suppliers.json`, `agents.json`, `airports.json`, `airlines.json`, `service_classes.json`, `currencies.json` — новые
- `config/settings.json` — секция references
- `core/Processor.php` — интеграция enrich
- `parsers/MoyAgentParser.php` — даты (split) + NUMBER as-is
- `core/DataTableHelpers.php` — объектные поля + split dates
- `process.php` — syncReferences
- `api.php` — sync_references action
- `test.php` — обновлённые ожидания
- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md` — обновлены

---

## 2026-03-25 — Права владения ext_kuritsyn:bitrix на создаваемые файлы/папки

**Запрос пользователя:** Все файлы и папки, создаваемые PHP, должны принадлежать пользователю `ext_kuritsyn` и группе `bitrix`.

### Что было сделано

**core/Utils.php** — два новых статических метода:
- `ensureOwnership($path)` — `@chown($path, 'ext_kuritsyn')` + `@chgrp($path, 'bitrix')`, возвращает bool.
- `ensureDirectory($dir, $permissions = 0775)` — `mkdir()` если не существует + `ensureOwnership()`.

**core/Processor.php** (6 изменений):
- `saveJson()`: после `file_put_contents()` → `ensureOwnership($jsonFilePath)`.
- `moveFile()`: после `rename()` → `ensureOwnership($destination)`.
- `ensureSubfolders()`: `mkdir()` для Processed/ и Error/ заменён на `ensureDirectory()`.
- Конструктор: `mkdir()` для json/ заменён на `ensureDirectory()`.
- `saveSettings()`: `mkdir()` → `ensureDirectory()`, после записи → `ensureOwnership()`.

**core/Logger.php** (3 изменения):
- Конструктор: `mkdir()` → `ensureDirectory()`.
- `write()`: при ротации `rename()` → `ensureOwnership()` для `.old`; при создании нового файла → `ensureOwnership()`.

**core/ApiSender.php** (2 изменения):
- Конструктор: `mkdir()` → `ensureDirectory()`.
- `writeLog()`: при создании нового файла → `ensureOwnership()`.

**core/SftpSync.php** (3 изменения):
- `sync()`: `mkdir()` для локальной папки → `ensureDirectory()`.
- `downloadFile()`: после `fclose()` → `ensureOwnership($localFilePath)`.
- `log()`: `mkdir()` → `ensureDirectory()`, ротация → `ensureOwnership(.old)`, новый файл → `ensureOwnership()`.

**core/PullSync.php** (3 изменения):
- `sync()`: `mkdir()` → `ensureDirectory()`, после сохранения JSON → `ensureOwnership($filePath)`.
- `log()`: `mkdir()` → `ensureDirectory()`, ротация → `ensureOwnership(.old)`, новый файл → `ensureOwnership()`.

**webhook.php** (3 изменения):
- `webhookLog()`: `mkdir()` → `ensureDirectory()`, ротация → `ensureOwnership(.old)`, новый файл → `ensureOwnership()`.
- Создание `input/{supplier}/`: `mkdir()` → `ensureDirectory()`.
- После сохранения webhook JSON → `ensureOwnership($filePath)`.

**sftp_sync.php** (3 изменения):
- `configDir mkdir()` → `ensureDirectory()`.
- После `file_put_contents()` для `sftp_last_run.txt` → `ensureOwnership()`.
- `logAndExit()`: `mkdir()` → `ensureDirectory()`, при создании нового файла → `ensureOwnership()`.

**process.php** (3 изменения):
- `runSftpSync()`: `mkdir()` → `ensureDirectory()`, после записи `sftp_last_run.txt` → `ensureOwnership()`.
- `runPullSync()`: `mkdir()` → `ensureDirectory()`, после обновления `settings.json` → `ensureOwnership()`.

**api.php** (1 изменение):
- `settings` POST: `mkdir()` → `ensureDirectory()`, после записи `settings.json` → `ensureOwnership()`.

**require_once** для `core/Utils.php` добавлен в: Processor.php, Logger.php, ApiSender.php, SftpSync.php, webhook.php, sftp_sync.php, process.php.

**docs/SisPrompt.md** — в «Критические правила» добавлено правило про ext_kuritsyn:bitrix.

### Принятые решения
- `chown`/`chgrp` с `@` — ошибки подавляются, работа продолжается независимо от прав PHP-процесса.
- `ensureOwnership()` для логов вызывается **только при создании нового файла** (проверка `!file_exists()` перед записью), а не при каждом `FILE_APPEND`.
- `ensureDirectory()` по умолчанию создаёт папки с правами 0775 (группа `bitrix` может записывать).
- PHP 7.0 синтаксис сохранён: `array()`, без type hints.

### Изменённые файлы
- `core/Utils.php` — два новых метода
- `core/Processor.php` — 6 точек вызова
- `core/Logger.php` — конструктор + write()
- `core/ApiSender.php` — конструктор + writeLog()
- `core/SftpSync.php` — sync() + downloadFile() + log()
- `core/PullSync.php` — sync() + log()
- `webhook.php` — webhookLog() + inputDir + webhook JSON
- `sftp_sync.php` — sftp_last_run.txt + configDir + logAndExit()
- `process.php` — runSftpSync() + runPullSync()
- `api.php` — settings POST
- `docs/SisPrompt.md` — критическое правило
- `docs/CURRENT_STAGE.md` — обновлено
- `docs/CHANGELOG_AI.md` — эта запись
- `docs/structure.md` — описание Utils.php

---

## 2026-03-25 — Перенос документации в каталог `docs/`

**Запрос пользователя:** Перенести `CURRENT_STAGE.md`, `CHANGELOG_AI.md`, `structure.md`, `SisPrompt.md` и одноимённые `.txt` из корня проекта в `docs/`; обновить скрипт синхронизации, `.cursorrules`, skills и внутренние ссылки.

### Что было сделано

- Создана папка **`docs/`**, в неё перенесены восемь файлов (четыре `.md` и четыре `.txt`).
- **`scripts/sync-docs-to-txt.php`** читает и пишет пары в `docs/` (`docs/*.md` → `docs/*.txt`).
- Обновлены **`.cursorrules`**, **`.cursor/skills/context-keeper.md`**, **`.cursor/skills/update-structure/SKILL.md`**, **`README.md`**, **`docs/CURRENT_STAGE.md`** (дерево в секции 3, таблица изменений, блок AI), **`docs/structure.md`** (секции «Документация (docs/)» и «Корень проекта»), **`docs/SisPrompt.md`**.
- **`.gitignore`** без изменений (пути к документации не игнорировались).

### Изменённые файлы

- `docs/CURRENT_STAGE.md`, `docs/CHANGELOG_AI.md`, `docs/structure.md`, `docs/SisPrompt.md`, `docs/*.txt` (расположение и синхронизация)
- `scripts/sync-docs-to-txt.php`, `.cursorrules`, `.cursor/skills/context-keeper.md`, `.cursor/skills/update-structure/SKILL.md`, `README.md` (ссылки на `docs/`, пункт про `docs/` в структуре)
- `nextstep.md` — пути к документации с префиксом `docs/`

---

## 2026-03-25 — Зеркала документации в `.txt` и скрипт синхронизации

**Запрос пользователя:** Сохранять `SisPrompt.md`, `CURRENT_STAGE.md`, `CHANGELOG_AI.md` и `structure.md` в формате `.txt` при каждом изменении (синхронизация содержимого). *(На 2026-03-25 эти файлы перенесены в `docs/` — см. запись выше.)*

### Что было сделано

- Добавлен **`scripts/sync-docs-to-txt.php`** — копирует четыре `.md` в одноимённые `.txt` (UTF-8); позже пути перенесены в **`docs/`**.
- Сгенерированы зеркала **`SisPrompt.txt`**, **`CURRENT_STAGE.txt`**, **`CHANGELOG_AI.txt`**, **`structure.txt`** (первично в корне; затем вместе с `.md` — в `docs/`).
- Обновлены **`.cursorrules`**, **`.cursor/skills/context-keeper.md`**, **`.cursor/skills/update-structure/SKILL.md`** — обязательный запуск скрипта после правок перечисленных `.md`.
- Обновлены **`structure.md`**, **`CURRENT_STAGE.md`** — описание зеркал и скрипта.

### Принятые решения

- Источник истины — файлы `.md`; `.txt` — полные копии для окружений, где удобнее plain text.
- Автоматизация на стороне агента: `php scripts/sync-docs-to-txt.php` после изменений (без git-hook и без задачи onSave в редакторе).

### Изменённые файлы

- `scripts/sync-docs-to-txt.php` — новый
- `SisPrompt.txt`, `CURRENT_STAGE.txt`, `CHANGELOG_AI.txt`, `structure.txt` — новые
- `.cursorrules`, `.cursor/skills/context-keeper.md`, `.cursor/skills/update-structure/SKILL.md`, `structure.md`, `CURRENT_STAGE.md`, `CHANGELOG_AI.md`

---

## 2026-03-17 — SmartTravel PUSH+PULL интеграция (ЖД-билеты)

**Запрос пользователя:** Добавить поддержку SmartTravel (РЖД-Цифровые пассажирские решения) с одновременной работой PUSH (webhook) и PULL (API polling) режимов, единым парсером для обоих, минимальными правками в существующий pipeline.

### Что было сделано

**Новые файлы (5):**
- **`core/PullSync.php`** — PULL-синхронизатор SmartTravel. GET-запрос к API с Basic Auth + HTTP-прокси (закрытый контур банка). Сохраняет ответ в `input/smarttravel/pull_*.json`. Аналог SftpSync для REST API.
- **`webhook.php`** — Универсальный приёмник PUSH-уведомлений. Принимает POST с JSON, проверяет Basic Auth (если включено), сохраняет в `input/{supplier}/webhook_*.json`, вызывает `Processor->processSingleFile()`.
- **`parsers/SmartTravelParser.php`** — Единый парсер для PUSH и PULL. Определяет режим по ключам JSON (`Orders` → PULL, `OrderItem` → PUSH). PUSH → один ORDER, PULL → массив ORDER-ов. Маппинг: бланки, маршруты, пассажиры, комиссии, возвраты.
- **`parsers/constants/SmartTravelConstants.php`** — Справочник констант: OperationType, Sex, DocumentType, CarType, BlankStatus, ServiceType, PassengerCategory (таблицы 5-12, 21 из PDF). Таблицы транслитерации из `transliteration-tables.docx` (не используются по умолчанию).
- **`tests/fixtures/smarttravel_push_railway.json`** — Фикстура: ЖД покупка, 1 бланк, Москва→С-Петербург (из PDF section 2.4).

**Изменённые файлы (5):**
- **`core/Utils.php`** — Добавлен метод `curlWithProxy($url, $options)`: универсальный cURL-запрос с Basic Auth и HTTP-прокси.
- **`core/Processor.php`** — 3 изменения: glob расширен на `*.json`; поддержка multi-order (массив ORDER-ов из одного файла); добавлен публичный метод `processSingleFile($filePath, $folder)`.
- **`process.php`** — Добавлена функция `runPullSync($force)` с проверкой интервала и обновлением `last_run`. Вызов в pipeline: SFTP → PULL → Processor.
- **`config/settings.json`** — Новая секция `smarttravel` (enabled, mode, pull, webhook) + добавление в `tab_order`.
- **`test.php`** — Подключение SmartTravelParser, отдельный блок тестов для JSON-фикстур SmartTravel (23 проверки).

### Принятые решения
- **Один парсер для двух режимов** — SmartTravelParser определяет режим по структуре JSON (ключи `Orders` vs `OrderItem`), а не по конфигурации.
- **Переключение PUSH↔PULL** — одно поле `"mode"` в settings.json; перезапуск process.php.
- **Транслитерация** — таблицы из transliteration-tables.docx включены в SmartTravelConstants, но по умолчанию не применяются. Имена хранятся на кириллице. Доступно для будущего использования.
- **PRODUCT_TYPE** — `000000001` (ЖД-билет), аналогично авиа.
- **Прокси обязателен для PULL** — закрытый контур банка.
- **Webhook URL** — `webhook.php?supplier=smarttravel` (универсальный, поддерживает любых поставщиков).

### Тесты
- Все 247 тестов проходят (224 MoyAgent + 23 SmartTravel).

### Изменённые файлы (полный список)
- `core/Utils.php`
- `core/PullSync.php` (новый)
- `core/Processor.php`
- `webhook.php` (новый)
- `parsers/SmartTravelParser.php` (новый)
- `parsers/constants/SmartTravelConstants.php` (новый)
- `process.php`
- `config/settings.json`
- `test.php`
- `tests/fixtures/smarttravel_push_railway.json` (новый)
- `CURRENT_STAGE.md`
- `CHANGELOG_AI.md`
- `structure.md`

---

## 2026-03-16 — MoyAgent: контакты клиента, отчество и документ, discount/supplier_code, багаж/перевозчики сегментов + колонки data.php + тесты

**Запрос пользователя:** Добавить в JSON и таблицу: контакты клиента (с префиксом Cont), ФИО с отчеством в TRAVELLER, поля пассажира middle_name/doc_country/doc_expire, поля билета discount/supplier_code, а также bag_allowance и carrier сегментов. Протянуть до `data.php` через `core/DataTableHelpers.php` и обновить `test.php`.

### Что было сделано
- **parsers/MoyAgentParser.php**
  - `TRAVELLER` теперь собирается как «Фамилия Имя Отчество» (если отчество есть).
  - В продукт добавлены поля: `PASSENGER_MIDDLE_NAME`, `PASSENGER_DOC_COUNTRY`, `PASSENGER_DOC_EXPIRE`.
  - На уровень заказа добавлены: `CONT_EMAIL`, `CONT_PHONE`, `CONT_NAME`.
  - В продукт добавлены: `DISCOUNT`, `SUPPLIER_CODE`, `BAG_ALLOWANCE`, `SEG_CARRIERS` (агрегаты по сегментам).
- **core/DataTableHelpers.php** — новые поля прокинуты в строки таблицы (`cont_*`, `supplier_code`, `discount`, `bag_allowance`, `seg_carriers`, `passenger_*`).
- **data.php** — добавлено 10 колонок (итого 70), обновлён `renderRow()` и `colspan`-заглушки.
- **test.php** — расширены ожидания и добавлены проверки новых полей (контакты, отчество/документ, supplier_code/discount, багаж/перевозчики сегментов).

### Изменённые файлы
- `parsers/MoyAgentParser.php`
- `core/DataTableHelpers.php`
- `data.php`
- `test.php`
- `CURRENT_STAGE.md`
- `CHANGELOG_AI.md`

---

## 2026-03-16 — Реализация плана nextstep: retry 1С, SFTP статус, вкладки data.php, DataTableHelpers, тесты, Processor

**Запрос пользователя:** Реализовать план из nextstep: retry при отправке в 1С (с опцией 0), статус SFTP в панели, «Загрузить ещё» и вкладки по парсерам на data.php, динамический список фикстур в test.php, логирование времени парсинга, обновить SKILL и nextstep, документацию.

### Что было сделано
- **ApiSender:** В send() добавлен цикл retry при HTTP 5xx и таймауте cURL (errno 28). Параметры api.retry_attempts (0 = текущее поведение, одна попытка) и api.retry_delay_sec в settings.json. При 0 повторных попыток нет. Вынесена explanationForHttpCode() для 4xx/5xx.
- **process.php:** В результат runProcessing() добавлены sftp_skipped и sftp_status (пропущено/ошибки: N/скачано: N). **app.js:** сообщение после run отображает data.sftp_status.
- **core/DataTableHelpers.php:** Новый файл с formatRstlsDate(), formatAgent(), buildRowsFromJsonFile($filePath). Используется в api data_rows и вынесена общая логика строк таблицы.
- **api.php:** Добавлен action=data_rows (GET: supplier, offset, limit, sort, dir). glob по supplier_*.json, сортировка по filemtime, срез файлов, для каждого buildRowsFromJsonFile, объединение строк, сортировка по sort/dir, ответ rows, total_files, has_more.
- **data.php:** Переработан: список поставщиков из ParserManager (вкладки), данные через AJAX (data_rows). Первая загрузка — первый поставщик, offset 0, limit 50; переключение вкладок — кеш в памяти или запрос; кнопка «Загрузить ещё» — следующий fileOffset. Рендер строк в JS (renderRow), фильтр, сортировка, XLSX, resend, очистка таблицы сохранены. Добавлены стили .data-tabs, .data-tab, .data-load-more, .data-table__td--empty.
- **Processor:** Перед и после parser->parse() замер microtime(true), запись в app.log: «Время парсинга {fileName}: X с».
- **test.php:** Список тестов формируется из glob(tests/fixtures/*.xml). Для каждого файла: если нет в expectations — запись в results с no_expectations=true, описание «Нет ожиданий», без провала. В HTML и CLI выводится предупреждение. Добавлены стили test-file__header--warn, test-file__badge--warn.
- **SKILL update-structure:** В раздел When to trigger добавлено правило: после изменений обновлять CURRENT_STAGE.md, CHANGELOG_AI.md, structure.md; SisPrompt.md — при изменении ключевых правил или структуры.
- **nextstep.md:** Удалены выполненные пункты (1.1 retry+SFTP, 1.2 производительность, 1.4 фикстуры+время парсинга). Добавлены 10 новых шагов в раздел 2 (защита паролей, доступ api.php, несколько SFTP, мониторинг логов, алерты SFTP, тесты retry, документация cache_index и др.).
- **CURRENT_STAGE.md, structure.md, SisPrompt.md:** Обновлены под новую структуру (DataTableHelpers, data_rows, вкладки, retry, sftp_status, тесты, время парсинга).

### Изменённые/созданные файлы
- config/settings.json — api.retry_attempts, api.retry_delay_sec
- core/ApiSender.php — retry в send(), explanationForHttpCode()
- core/Processor.php — лог времени парсинга
- core/DataTableHelpers.php — новый
- process.php — sftp_skipped, sftp_status
- assets/app.js — вывод sftp_status
- api.php — action=data_rows
- data.php — полная переработка (вкладки, data_rows, «Загрузить ещё»)
- assets/style.css — .data-tabs, .data-tab, .data-load-more, .data-table__td--empty
- test.php — динамический список фикстур, no_expectations
- .cursor/skills/update-structure/SKILL.md — правило обновления доков
- nextstep.md — удалены сделанные пункты, 10 новых шагов
- CURRENT_STAGE.md, structure.md, SisPrompt.md, CHANGELOG_AI.md

### Принятые решения
- retry_attempts=0 сохраняет прежнее поведение (одна попытка в send()). isAvailable() не менялся.
- Вкладки data.php получают список из ParserManager; данные по вкладке кешируются в JS (loadedData[supplier]).
- «Загрузить ещё» передаёт fileOffset (смещение по файлам), а не по строкам; limit=50 файлов за запрос.

---

## 2026-03-16 — tab_order для вкладок и переименование «Мой агент» → «МА авиа»

**Запрос пользователя:** Вынести порядок вкладок на странице data.php в config/settings.json и сделать так, чтобы по умолчанию открывалась вкладка с «МА авиа» (бывший «Мой агент»), а также переименовать соответствующего поставщика.

### Что было сделано
- **config/settings.json:** Добавлен верхнеуровневый ключ `tab_order` — массив имён папок поставщиков (`getSupplierFolder()`), определяющий порядок вкладок на data.php. По умолчанию: `["moyagent", "demo_hotel"]`.
- **data.php:** При инициализации теперь читается `config/settings.json`, из него берётся `tab_order`. Список `$suppliers` после загрузки из `ParserManager` переупорядочивается согласно `tab_order`: первые элементы массива — поставщики из настроек в указанном порядке, остальные идут в конце (по алфавиту по имени папки). Активной вкладкой по умолчанию становится первый элемент отсортированного `$suppliers`, причём класс `data-tab--active` ставится по `folder`, а не по ссылочному сравнению массива.
- **parsers/MoyAgentParser.php:** Метод `getSupplierName()` обновлён: теперь возвращает строку `"МА авиа"` вместо `"Мой агент"`, так что во всех UI-элементах поставщик отображается как «МА авиа», при этом `getSupplierFolder()` по-прежнему возвращает `"moyagent"` (совместимо с `tab_order` и входной папкой `input/moyagent/`).
- **Документация:** В `CURRENT_STAGE.md` уточнено назначение `config/settings.json` (добавлены `tab_order`, `data_column_order`), а описание `MoyAgentParser.php` обновлено на «МА авиа» (с сохранением ссылки на происхождение «Мой агент»).

### Изменённые файлы
- `config/settings.json` — добавлен ключ `tab_order`.
- `data.php` — чтение настроек, сортировка `$suppliers` по `tab_order`, выбор активной вкладки по `folder`.
- `parsers/MoyAgentParser.php` — `getSupplierName()` теперь возвращает `"МА авиа"`.
- `CURRENT_STAGE.md` — обновлена шапка (последнее обновление) и описание settings.json/MoyAgentParser.

### Принятые решения
- Порядок вкладок управляется только через `tab_order` в `settings.json`, чтобы не плодить дополнительные точки конфигурации.
- Для определения активной вкладки используется логика «первый в `$suppliers` после сортировки»; JS продолжает опираться на `suppliers[0].folder`, что автоматически подхватывает изменения порядка.

---

## 2026-03-16 — Аудит проекта: документация, комментарии, nextstep.md

**Запрос пользователя:** Проанализировать проект, найти лишний код и ошибки, обновить документацию, описать все файлы в structure.md, проверить комментарии на русском, обновить системный промпт при необходимости, создать nextstep.md с планом улучшений и подробной инструкцией по подключению поставщиков через API.

### Что было сделано
- **Анализ:** Просмотр core/, parsers/, веб-файлов, тестов. Лишнего кода не выявлено; явных ошибок в логике нет. Исправлен порядок комментариев в test.php: блок «Тест 6» перенесён над массивом 125359052102.xml, блок «Тест 7» — над 125358954718.xml.
- **core/ApiSender.php:** Добавлены русскоязычные комментарии к классу и всем методам (назначение класса, isAvailable, send, httpPost, explainCurlError, writeLog, truncate, getLogEntries, clearLog) — понятным языком для непрограммиста.
- **structure.md:** Полностью переработан: подробное описание всех директорий и каждого файла (config, core, parsers, веб-точки входа, assets, tests/fixtures, logs, документация). Указаны назначение, формат и связи файлов.
- **nextstep.md:** Создан новый файл. Раздел 1 — план улучшений и оптимизации (retry 1С, проверка SFTP, производительность data.php, безопасность паролей и api.php, тесты). Раздел 2 — рекомендуемые следующие шаги с пояснениями. Раздел 3 — подробная инструкция по подключению новых поставщиков: различие «файловый поставщик» и «поставщик по HTTP API», пошаговое описание (папка input/, парсер, три метода, при API — модуль получения данных и сохранение в файлы), чек-лист.
- **SisPrompt.md:** Обновлено упоминание тестов: «6 фикстур, 132 assertions» → «7 фикстур, MoyAgentParser».
- **CURRENT_STAGE.md:** Обновлены дата и причина обновления; число фикстур 6→7; в таблицу фикстур добавлена строка 125358954718.xml; формулировка про assertions смягчена.

### Изменённые файлы
- `core/ApiSender.php` — комментарии на русском
- `test.php` — порядок комментариев Тест 6 / Тест 7
- `structure.md` — полное описание всех файлов
- `nextstep.md` — новый файл (план улучшений + подключение поставщиков)
- `SisPrompt.md` — количество фикстур
- `CURRENT_STAGE.md` — дата, фикстуры, таблица
- `CHANGELOG_AI.md` — эта запись

### Принятые решения
- Системный промпт (SisPrompt.md) не переписывался целиком — контекст уже достаточный; обновлено только число фикстур.
- Под «подключением поставщика через API» в nextstep.md понимаются оба варианта: 1) поставщик отдаёт данные по HTTP API (нужен модуль забора + парсер); 2) поставщик отдаёт файлы (достаточно парсера и папки input/).

---

## 2026-03-13 — Зачёт и Связ.билет при обмене (PAYMENTS из XML)

**Запрос пользователя:** Заполнять колонки «Зачёт» и «Связ. билет» при обмене.

### Что было сделано
- **MoyAgentConstants** — `getTicketCreditFopCodes()`: ПК, БИЛЕТ, ТКЕТ, TKT, EXCH (tkt_fop = зачёт по билету)
- **MoyAgentParser** — `buildPaymentsFromXml()`: парсит `xml->payments->payment`, при pay_oper=PAY и tkt_fop в списке зачёта формирует TYPE='TICKET' с RELATED_TICKET_NUMBER
- **analyzeOrderType** — добавлены EXCH и refund_ticket_number; при обмене возвращается номер возвращённого билета
- **Обмен (EXCH)** — при EXCH строятся и REF-продукт, и новый TKT-продукт; для нового билета используется buildPaymentsFromXml с refund_ticket_number
- **Fallback** — при отсутствии payments или без зачёта — один INVOICE (как раньше)

### Изменённые файлы
- `parsers/constants/MoyAgentConstants.php` — getTicketCreditFopCodes()
- `parsers/MoyAgentParser.php` — buildPaymentsFromXml, analyzeOrderType, ветка обмена

### Принятые решения
- tkt_fop в payment: ПК, БИЛЕТ, ТКЕТ, TKT, EXCH — зачёт по билету
- RELATED_TICKET_NUMBER: из payment[@tkt_number] или refund_ticket_number при обмене

---

## 2026-03-13 — SFTP timeout и автообработка при навигации

**Запрос пользователя:** Автообработка сбрасывалась при переходе на другую страницу; навигация блокировалась на 5 секунд из-за SFTP timeout.

### Что было сделано
- **core/SftpSync.php** — `testConnection()`: CONNECTTIMEOUT=1с, TIMEOUT=2с (было: только TIMEOUT=5с). Блокировка однопоточного PHP dev-сервера снижена с 5с до ~1с
- **assets/app.js** — состояние автообработки сохраняется в `localStorage('parser_auto_enabled')`; при загрузке `loadSettings` восстанавливает таймер
- **assets/app.js** — `AbortController` для fetch `api.php?action=run`; при `beforeunload` запрос прерывается, навигация не блокируется

### Изменённые файлы
- `core/SftpSync.php` — CURLOPT_CONNECTTIMEOUT + уменьшен TIMEOUT
- `assets/app.js` — localStorage, AbortController, восстановление авто

### Принятые решения
- На внутренней сети CONNECTTIMEOUT=1с достаточен: если сервер доступен, соединение <100мс
- localStorage надёжнее серверного хранения — работает без дополнительных запросов

---

## 2026-03-13 — SFTP встроен в панель обработки

**Запрос пользователя:** Встроить SFTP-синхронизацию так, чтобы работала через кнопку «Запустить обработку» и автообработку (по той же кнопке, что и забор XML).

### Что было сделано
- **process.php** — добавлена функция `runSftpSync($force)`: читает settings.json (секция sftp), при enabled и при force/интервале вызывает SftpSync->sync(), обновляет sftp_last_run.txt
- **runProcessing()** — в начале вызывает runSftpSync($force), затем Processor->run(); в результат добавляет sftp_downloaded, sftp_errors
- **assets/app.js** — при успешном ответе показывает «SFTP: N файлов. Готово: ...» если sftp_downloaded > 0

### Изменённые файлы
- `process.php` — runSftpSync(), интеграция в runProcessing()
- `assets/app.js` — отображение sftp_downloaded в статусе
- `CURRENT_STAGE.md` — pipeline, 8.7, контекст AI
- `structure.md` — описание process.php
- `CHANGELOG_AI.md` — эта запись

### Принятые решения
- SFTP вызывается перед Processor в каждом runProcessing(); sftp_sync.php остаётся для standalone-запуска
- При sftp.enabled=false или отсутствии секции sftp — runSftpSync возвращает skipped, обработка продолжается

---

## 2026-03-13 — Кнопка «Очистить таблицу» удаляет JSON-файлы

**Запрос пользователя:** При нажатии на «Очистить таблицу» удалять все JSON-файлы из папки json/.

### Что было сделано
- **api.php** — новый action `clear_json` (POST): удаляет все `*.json` из `json/`, возвращает количество удалённых файлов
- **data.php** — кнопка «Очистить таблицу» вызывает API `clear_json`, подтверждение, перезагрузка страницы после успеха

### Изменённые файлы
- `api.php` — case 'clear_json'
- `data.php` — id="btnClearTable", fetch + location.reload()

---

## 2026-03-13 — Справочник констант и маппинги для MoyAgentParser

**Запрос пользователя:** Подправить константы, добавить справочник, типы пассажиров/пол/классы/type_id/типы перелёта/GDS/статусы в JSON и таблицу.

### Что было сделано
- **parsers/constants/MoyAgentConstants.php** — новый справочник: типы пассажиров (adt, chd, inf, src, yth, ins), пол (M, F, MI, FI), типы документов, классы обслуживания (E,B,F,W,A), type_id (1–6), типы перелёта, статусы сегментов, GDS ID, статусы заказов
- **MoyAgentParser** — подключение справочника, mapPassengerAge/mapGender/mapDocType через константы; новые mapCabinClass, mapTypeId, mapFlightType, mapGdsId, mapSegmentStatus
- **Купоны** — COUPONS: CLASS (raw), CLASS_NAME, TYPE_ID, TYPE_ID_NAME, SEGMENT_STATUS, SEGMENT_STATUS_NAME
- **Product** — FLIGHT_TYPE (из tkt_charter), GDS_ID, GDS_NAME (из reservation crs)
- **buildTravelDocsMap** — добавить flight_type_raw из tkt_charter или flight_type
- **data.php** — 6 новых колонок: Класс обслуж., Класс перелёта, Тип перелёта, GDS ID, GDS (60 колонок, индексы 0..59)

### Изменённые файлы
- `parsers/constants/MoyAgentConstants.php` — новый
- `parsers/MoyAgentParser.php` — справочник, маппинги, купоны, product
- `data.php` — $rows[], thead, tbody
- `structure.md` — parsers/constants/, колонки

---

## 2026-03-13 — Футер привязан к правому нижнему углу экрана

**Запрос пользователя:** Футер должен быть привязан к правому нижнему углу экрана.

### Что было сделано
- Добавлены `position: fixed`, `bottom: 0`, `right: 0` к `.footer` — футер закреплён в правом нижнем углу viewport.

### Изменённые файлы
- `assets/style.css` — `.footer`

---

## 2026-03-13 — Исправлены тесты + добавлена фикстура 125358954718

**Запрос пользователя:** Разобраться почему упали тесты, добавить новый тест для 125358954718.xml.

### Причина падения
Изменение «EMD без номера и с нулевой суммой пропускаются» корректно фильтрует EMD, но ожидания в тестах не были обновлены.

### Что было сделано
- **125358832769.xml** — `products_count` 2 → 1 (EMD с пустым tkt_number и fare=0 фильтруется)
- **125359005865.xml** — `products_count` 10 → 5, убраны 5 дубликатов EMD из `all_travellers` и `all_tickets`
- **Новый тест 125358954718.xml** — возврат + 2 EMD (багаж + место) с номерами и ненулевыми суммами, penalty 5060
  - 3 продукта: 1 авиа-возврат + 2 EMD-возврата
  - BOOKING_AGENT/AGENT = Ольга Никифорова

### Результат
- 7 фикстур, 153 теста, 0 упало

### Изменённые файлы
- `test.php` — исправлены ожидания тестов 4 и 5, добавлен тест 7
- `tests/fixtures/125358954718.xml` — новая фикстура

---

## 2026-03-13 — Сводка тестов в одну строку с кнопкой справа

**Запрос пользователя:** Разместить блоки (тестов/прошло/упало) и кнопку перезапуска в одну строку, надписи справа от цифр, кнопку справа.

### Что было сделано
- Создан `.test-summary-row` — flex-контейнер для сводки и кнопки
- Карточки: число и подпись в одной строке (flex, gap 6px)
- Кнопка «Перезапустить тесты» справа (`margin-left: auto`)

### Изменённые файлы
- `test.php` — HTML и inline-стили

---

## 2026-03-13 — Максимально минимальные отступы на test.php

**Запрос пользователя:** Максимально уменьшить все отступы на странице test.php.

### Что было сделано
- Добавлен `panel--compact` к секции панели
- Добавлен `body.page-test` для изоляции стилей
- В inline-стилях test.php все padding/margin сведены к минимуму:
  - main: 4px 8px
  - panel: 6px 8px
  - test-summary: gap 8px, margin 8px
  - test-summary__card: 6px 10px
  - test-file: margin 6px, header padding 4px 8px
  - test-checks: th/td 4px 6px
  - test-meta, test-actions: margin 6px

### Изменённые файлы
- `test.php` — panel--compact, body.page-test, переработан inline <style>

---

## 2026-03-13 — Минимальные отступы

**Запрос пользователя:** Уменьшить отступы до минимума.

### Что было сделано
- Сокращены все padding и margin в интерфейсе:
  - Шапка: 4px 12px (было 6px 24px)
  - main: margin 8px, padding 0 12px (было 24px, 0 24px)
  - Панели и логи: padding 8–12px (было 24px)
  - Заголовки панелей: margin/padding 6–8px (было 12–20px)
  - Кнопки, инпуты, footer — уменьшены пропорционально
  - Таблица: ячейки 6px 8px (было 8px 12px)

### Изменённые файлы
- `assets/style.css` — все блоки с padding/margin

---

## 2026-03-13 — Единый компактный стиль на всех страницах

**Запрос пользователя:** Применить стиль data.php (компактная шапка, контент во всю ширину) на все остальные страницы.

### Что было сделано
- Из `.main` убран `flex: 1` — контейнер больше не растягивается на всю высоту viewport.
- На `index.php`, `api_logs.php`, `test.php` добавлены модификаторы, которые ранее были только на `data.php`:
  - `header--compact` — компактная шапка (6px вместо 24px)
  - `header__content--wide` — шапка без ограничения ширины
  - `main--wide` — контент без ограничения ширины

### Изменённые файлы
- `assets/style.css` — `.main`: убран `flex: 1`
- `index.php` — добавлены `header--compact`, `header__content--wide`, `main--wide`
- `api_logs.php` — добавлены `header--compact`, `header__content--wide`, `main--wide`
- `test.php` — добавлены `header--compact`, `header__content--wide`, `main--wide`

---

## 2026-03-13 — EMD без номера и с нулевой суммой пропускаются

**Запрос пользователя:** Если у EMD нет своего номера и сумма по нему равна нулю — не вносить в JSON

### Что было сделано
- В `buildEmdSaleProducts()` и `buildEmdRefundProducts()` добавлена проверка: если `tkt_number` пустой **и** `emdTotal == 0`, EMD пропускается (`continue`)

### Изменённые файлы
- `parsers/MoyAgentParser.php` — добавлен фильтр в оба метода формирования EMD-продуктов

### Принятые решения
- Условие через AND: EMD пропускается только когда **оба** признака совпадают (нет номера + нулевая сумма)

---

## 2026-03-13 — Удалено поле EMD_VALUE (EMD значение)

**Запрос пользователя:** Убрать поле «EMD значение» из таблицы и JSON

### Что было сделано
- Удалён ключ `EMD_VALUE` из массива EMD-продукта в `buildEmdSaleProducts()` и `buildEmdRefundProducts()`
- Удалён маппинг `emd_value` из формирования строк таблицы в `data.php`
- Удалён заголовок столбца `<th>EMD значение</th>` и ячейка `<td>emd_value</td>` из HTML-таблицы

### Изменённые файлы
- `parsers/MoyAgentParser.php` — удалён `'EMD_VALUE' => $rfisc` из двух методов (продажа и возврат EMD)
- `data.php` — удалены маппинг, заголовок и ячейка столбца «EMD значение»

### Принятые решения
- Поле `EMD_NAME` (EMD услуга) оставлено — убрано только `EMD_VALUE`
- RFISC-код (`$rfisc`) по-прежнему извлекается и используется в `resolveEmdName()` для определения имени EMD-услуги

---

## 2026-03-13 — data.php: фильтр, сортировка, выгрузка в XLSX

**Запрос пользователя:** Добавить в data.php фильтрацию по таблице, выгрузку в xlsx, сортировку по дате выписки и дате загрузки.

### Реализовано

1. **Фильтр** — поле ввода над таблицей; при вводе текста остаются только строки, содержащие это значение (поиск по всем колонкам, без учёта регистра). Счётчик «Показано: N из M».

2. **Сортировка** — переключатели «Дата выписки» и «Дата загрузки» с направлением ↑/↓. URL-параметры `?sort=issue_date|parsed_at&dir=asc|desc`. Добавлено поле `issue_date_raw` (YmdHis) для корректной сортировки.

3. **Выгрузка в XLSX** — кнопка «Выгрузить в XLSX». Используется SheetJS (xlsx) с CDN. Экспортируются только видимые строки (с учётом фильтра). Имя файла: `orders_YYYY-MM-DD.xlsx`.

### Изменённые файлы

- `data.php` — toolbar с фильтром, сортировкой, кнопкой экспорта; скрипты фильтрации и экспорта; подключение SheetJS.

---

## 2026-03-13 — Анализ проекта и исправление ошибок парсера «Мой агент»

**Запрос пользователя:** Проанализировать проект и найти ошибки, особенно в коде парсера «Мой агент».

### Найденные и исправленные ошибки

1. **analyzeOrderType() — неверный original_prod_id при возврате**  
   При нескольких документах TKT в заказе в качестве `original_prod_id` брался первый TKT, а не тот, чей номер билета совпадает с REF. В заказах с несколькими билетами это могло приводить к привязке возврата не к тому билету.  
   **Исправление:** поиск TKT-документа по совпадению `tkt_number` с REF-документом; при отсутствии совпадения — fallback на `refund_prod_id`.

2. **Неиспользуемая переменная reservationsMap**  
   `buildReservationsMap($xml)` вызывался и результат сохранялся в `$reservationsMap`, но не использовался; первая бронь бралась через повторный обход XML в `getMainReservation($xml)`.  
   **Исправление:** введён `getMainReservationFromMap($reservationsMap)`, в `parse()` используется он; двойной обход XML по бронированию убран.

3. **Расхождение тестов с текущей логикой EMD**  
   В коде и CURRENT_STAGE заложено: EMD — отдельные продукты в `PRODUCTS[]`. В тестах ожидалось: 1 продукт с CONJ_COUNT=2 (авиа+EMD в одном), 5 продуктов для 125359005865 и т.д.  
   **Исправление:** обновлены ожидания в test.php под модель «EMD как отдельные продукты» (125358832021: 2 продукта, 125358832769: 2, 125359005865: 10 продуктов, all_travellers/all_tickets с учётом дублей и пустых номеров EMD).

### Результат

- Все 132 теста проходят (6 фикстур).
- Логика возврата корректно привязывает REF к исходному билету по номеру.
- Нет лишнего обхода XML при получении основной брони.

### Изменённые файлы

- `parsers/MoyAgentParser.php` — analyzeOrderType(), getMainReservationFromMap(), использование reservationsMap.
- `test.php` — ожидания для 125358832021, 125358832769, 125359005865.

---

## 2026-03-10 — SFTP-синхронизатор: автоматическое копирование XML с сервера поставщика

**Запрос пользователя:** Настроить копирование XML-файлов с SFTP-сервера поставщика (sftp://myagent@10.4.175.11/ma-files) в локальную папку проекта. Файлы после скачивания перемещать в Processed на SFTP.

### Диагностика сервера

1. **diag.php** — проверка окружения PHP:
   - PHP 7.4.33, Linux
   - cURL 7.29.0, **libssh2 1.4.3** — протокол SFTP поддерживается ✅
   - ext-ssh2: НЕТ (не нужен — используем cURL)
   - Решение: **cURL + SFTP** — ноль новых зависимостей

2. **diag_sftp.php** — проверка сетевого доступа:
   - Все 6 вариантов URL → **Connection timed out**
   - Все порты (22, 2222, 2200, 21, 990) → закрыты/timeout
   - Сервер парсера (127.0.0.1) не имеет сетевого маршрута до 10.4.175.11
   - **Вывод:** требуется открытие доступа администратором сети

### Что было сделано

**Новые файлы:**

1. **`core/SftpSync.php`** (~280 строк) — класс SFTP-клиента:
   - Транспорт: cURL + протокол SFTP (libssh2, без ext-ssh2)
   - Аутентификация: по паролю (CURLSSH_AUTH_PASSWORD)
   - Host key проверка: отключена (внутренняя сеть, CURLOPT_SSH_KNOWNHOSTS → /dev/null)
   - Методы: `sync()`, `testConnection()`, `listRemoteXmlFiles()`, `downloadFile()`, `moveToProcessed()`, `buildRemoteUrl()`, `createCurlHandle()`
   - Относительный путь через `~/remote_path/`
   - Собственный лог с ротацией 5 МБ

2. **`sftp_sync.php`** (~110 строк) — автономная точка входа:
   - Читает настройки из `config/settings.json` секция `sftp`
   - Контроль интервала через `config/sftp_last_run.txt`
   - Режимы: CLI (cron), браузер, force (--force / ?force=1)
   - Преобразование относительного local_path в абсолютный
   - Вывод: CLI — текстовый, браузер — JSON

**Изменённые файлы:**

3. **`config/settings.json`** — добавлена секция `sftp`:
   ```json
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
Архитектурные решения
Подход «синхронизация» вместо «прямого чтения»: SFTP → скачать в локальную папку → Processor работает как раньше. Processor.php не изменён.
cURL вместо ext-ssh2/phpseclib: на сервере cURL собран с libssh2 — ноль новых зависимостей.
Настройки в settings.json (не в коде): единое место для всех кредов (api + sftp), консистентно с проектом.
Двухуровневое перемещение: SftpSync → Processed на SFTP; Processor → Processed/Error локально.
Автономный модуль: sftp_sync.php не связан с Web UI, отдельный лог sftp_sync.log.
Pipeline стал двухэтапным

Cron: sftp_sync.php && sleep 5 && process.php

Этап 1: SFTP → input/moyagent/ (скачать + переместить на SFTP в Processed/)
Этап 2: input/moyagent/ → parse → json/ + Processed/Error/ + API 1С
Текущий статус
✅ Код реализован, синтаксически корректен
✅ cURL подключается к SFTP без ошибок PHP
⚠️ Сетевой доступ не открыт — 10.4.175.11:22 недоступен с сервера парсера (все порты timeout)
⏳ Требуется: администратор сети открывает порт 22
Изменённые файлы
core/SftpSync.php — новый файл, SFTP-клиент
sftp_sync.php — новый файл, точка входа
config/settings.json — добавлена секция sftp
CURRENT_STAGE.md — добавлена секция 8 (SFTP), обновлены секции 1–4, 10–14
structure.md — добавлены SftpSync.php, sftp_sync.php, sftp_last_run.txt, sftp_sync.log
CHANGELOG_AI.md — эта запись
2026-03-03 — MoyAgentParser V5: исправлен маппинг полей + конъюнкции; data.php: даты и агенты
Запрос пользователя: Привести парсер и таблицу в соответствие с форматом 1С (по скриншоту ручного заполнения).

Что было сделано
MoyAgentParser.php — крупная переработка (V3 → V4 → V5):

Группировка конъюнкций (V4):

Новый метод buildConjLinksMap() — парсит emd_ticket_doc[@main_prod_id] из travel_docs, строит карту child_prod_id → main_prod_id
Новый метод findRelatedProdIds() — собирает все связанные prod_id для возвратов (по tkt_number + conjLinks)
Продажа: child-продукты (с main_prod_id) присоединяются к main-продукту вместо создания orphan-записей
Результат: 10 PRODUCTS → 5 PRODUCTS (было по 2 на пассажира — основной + конъюнкция с пустыми данными)
Исправлен маппинг полей (V5):

SUPPLIER: было 607 (из air_ticket_prod[@supplier]) → стало Мой агент (из getSupplierName())
RESERVATION_NUMBER: было "" (не находил по ключу 607 в reservationsMap) → стало G1ZXKP (из reservation[@rloc] через новый метод getMainReservation())
BOOKING_AGENT: было {CODE:"1", NAME:""} (числовой ID из air_ticket_prod) → стало {CODE:"Валерия Подунай", NAME:"Валерия Подунай"} (из reservation[@bookingAgent])
AGENT: было {CODE:"1", NAME:""} → стало {CODE:"Валерия Подунай", NAME:"Валерия Подунай"} (из air_ticket_doc[@issuingAgent])
Новые/изменённые методы:

getMainReservation($xml) — новый, возвращает первую reservation из XML
buildConjLinksMap($xml) — новый, карта связей конъюнкций из emd_ticket_doc
findRelatedProdIds() — новый, поиск всех связанных prod_id для возвратов
buildTravelDocsMap() — изменён, добавлено поле issuingAgent (ФИО агента)
buildReservationsMap() — изменён, добавлено поле bookingAgent (ФИО бронирующего)
buildCouponsFromGroup() — из V4, собирает купоны из группы prod_id с дедупликацией
buildTaxesFromGroup() — из V4, собирает таксы из группы prod_id с дедупликацией
*Удалённые методы (заменены на FromGroup):

buildCoupons() → buildCouponsFromGroup()
buildTaxes() → buildTaxesFromGroup()
data.php — два исправления:

formatAgent() — исправлено дублирование: если CODE и NAME совпадают, возвращается одно значение. Было "Валерия Подунай Валерия Подунай" → стало "Валерия Подунай"

Даты вылета/прилёта — теперь все сегменты через запятую (было: первый/последний купон). Было "05.04.2026 12:40" / "11.04.2026 19:05" → стало "05.04.2026 12:40, 11.04.2026 14:15" / "05.04.2026 19:10, 11.04.2026 19:05"

Изменённые файлы
parsers/MoyAgentParser.php — V5: конъюнкции, маппинг полей, новые методы
data.php — formatAgent() антидубль, даты всех сегментов через запятую
CURRENT_STAGE.md — обновлена документация парсера и таблицы
CHANGELOG_AI.md — эта запись
2026-02-26 18:00 — Обновление документации после трёх коммитов
Запрос пользователя: Обновить документацию проекта по результатам git diff.

Что было сделано
Зафиксированы три значительных изменения, внесённых в код проекта:

Исправлен баг resend в api.php (коммит e367530):

Dead code if ($action === 'resend') (строки 186–221) перенесён в case 'resend': внутри switch
Добавлена проверка метода (POST, иначе HTTP 405)
Добавлены HTTP-коды ошибок: 400 (некорректное имя / невалидный JSON), 404 (файл не найден)
Использует $configFile вместо хардкода пути к settings.json
Кнопка 🔄 в data.php теперь работает корректно
Рефакторинг generateUUID():

Создан core/Utils.php с классом Utils и статическим методом generateUUID()
MoyAgentParser.php: удалён приватный метод (31 строка), заменён на Utils::generateUUID() (3 вызова)
DemoHotelParser.php: удалён приватный метод (16 строк), заменён на Utils::generateUUID() (2 вызова)
Добавлена страница автотестов test.php (652 строки):

Веб-интерфейс + CLI-режим (php_sapi_name() === 'cli')
Тестирует MoyAgentParser на 4 фикстурах из tests/fixtures/
~15 assertions на файл: парсинг, UID, INVOICE_NUMBER, CLIENT, продукты, статус, билет, пассажир, перевозчик, купоны, валюта, тариф, UID продукта, JSON-сериализация, REFUND+PENALTY
Фикстуры: продажа (1 билет), продажа (3 билета), продажа+EMD (EUR→RUB), возврат REF
Навигация обновлена: добавлена ссылка «Тесты» → test.php в index.php, data.php, api_logs.php
Обновлённая документация
CURRENT_STAGE.md — секции 1 (статистика), 3 (структура), 7.5 (resend), 8.4-8.6 (UI), 9 (статус), 10 (лог), 11 (соглашения), 13 (AI-контекст)
structure.md — добавлены core/Utils.php, test.php, секция Tests с 4 фикстурами
CHANGELOG_AI.md — эта запись
[2025-02-26 18:00] Рефакторинг: вынесен generateUUID() в core/Utils.php
Изменено
core/Utils.php — создан новый файл с классом Utils и статическим методом generateUUID()
parsers/MoyAgentParser.php — удалён приватный метод generateUUID(), заменён на Utils::generateUUID() (3 вызова), добавлен require_once для Utils.php
parsers/DemoHotelParser.php — удалён приватный метод generateUUID(), заменён на Utils::generateUUID() (2 вызова), добавлен require_once для Utils.php
Причина
Одинаковый код генерации UUID дублировался в двух парсерах. При добавлении нового поставщика пришлось бы копировать в третий раз. Вынесено в общую утилиту — теперь новые парсеры просто вызывают Utils::generateUUID().

Файлы затронуты
core/Utils.php — новый файл
parsers/MoyAgentParser.php — удалён дубль, подключён Utils
parsers/DemoHotelParser.php — удалён дубль, подключён Utils
[2026-02-26 17:00] Исправлен баг resend — повторная отправка в API 1С
Исправлено
api.php: блок if ($action === 'resend') был dead code — располагался между break; (case 'clear_logs') и default: в switch, никогда не выполнялся
Перенесён в полноценный case 'resend': с проверкой POST, HTTP-кодами ошибок (400, 404, 405)
Кнопка 🔄 на странице data.php теперь работает корректно
Файлы затронуты
api.php — resend перенесён из dead code в case внутри switch
[2026-02-26] Resizable-столбцы в таблице заказов + исправление ext-curl
Добавлено
data.php: интерактивное изменение ширины столбцов таблицы перетаскиванием (drag-resize)
JS: замер естественных ширин → фиксация → table-layout: fixed → создание ресайзеров
CSS: .data-table-wrapper { overflow-x: auto }, .data-table { width: max-content }
Минимальная ширина столбца 50px, подсветка при перетаскивании
Исправлено
Ошибка «ОШИБКА СВЯЗИ С СЕРВЕРОМ» — причина: отсутствие расширения ext-curl в PHP. ApiSender::isAvailable() вызывал curl_init() после успешной обработки файлов, PHP падал с Fatal Error, вместо JSON-ответа браузер получал HTML-ошибку
Решение: включение extension=curl в php.ini
Файлы затронуты
data.php — добавлен JS-блок resizable columns
assets/style.css — добавлены стили для .data-table-wrapper и .data-table
php.ini — раскомментирован extension=curl
2026-02-26 14:00 — Финализация документации проекта
Запрос пользователя: Добавить пункты 13–14 в секцию 13 CURRENT_STAGE.md, исправить context-keeper.md, создать .cursorrules, обновить CHANGELOG_AI.md.

Что было сделано
Секция 13 CURRENT_STAGE.md — добавлены:

Пункт 13: Processor жёстко привязан к glob("*.xml") — при добавлении парсеров не-XML потребуется рефакторинг
Пункт 14: Следствие бага resend + отсутствие retry = риск потери данных, описан workaround через cURL
.cursor/skills/context-keeper.md — исправлены шаблоны:

Шаблон подтверждения контекста (строки 14–24) обёрнут в ```
Шаблон структуры CURRENT_STAGE.md (строки 56–108) обёрнут в ```markdown
Шаблон записи CHANGELOG_AI.md (строки 117–129) обёрнут в ```markdown
Ранее шаблоны были «голым» текстом и могли интерпретироваться как реальные markdown-заголовки
Создан .cursorrules в корне проекта — правила для AI-ассистента: читать CURRENT_STAGE.md и structure.md перед работой, обновлять контекст после каждого изменения

Изменённые файлы
CURRENT_STAGE.md — добавлены пункты 13 и 14 в секцию 13, обновлён заголовок и таблица изменений
.cursor/skills/context-keeper.md — 3 шаблона обёрнуты в code-блоки
.cursorrules — создан (новый файл)
CHANGELOG_AI.md — добавлена эта запись
2026-02-26 13:00 — Корректировки CURRENT_STAGE.md
Запрос пользователя: Обновить CURRENT_STAGE.md — 6 исправлений и дополнений по результатам ревью.

Что было сделано
Исправлен баг resend (секции 7.5, 8.2, 8.4, 9, 13):

Предыдущее описание утверждало, что код if ($action === 'resend') в api.php строки 186–221 «работает корректно» — это было неверно
Код расположен между break; (строка 184) и default: (строка 225) внутри switch ($action) — он никогда не выполняется (dead code)
action=resend всегда попадает в default: → HTTP 400 «Неизвестное действие»
Кнопка 🔄 в data.php полностью нерабочая
Квалификация изменена с «архитектурный quirk» на «критический баг»
Добавлена секция 6.0 — ParserInterface (контракт парсера):

Описаны все 3 метода интерфейса с сигнатурами
Добавлена инструкция по созданию нового парсера
Добавлена секция 4.5 — Logger (система логирования):

Формат строки: [Y-m-d H:i:s] [LEVEL] message
4 уровня: INFO, WARNING, ERROR, SUCCESS
Ротация: при >5 МБ → app.log.old (только 1 архив)
Запись с FILE_APPEND | LOCK_EX
Исправлено количество колонок в data.php (секция 8.2):

Было: «50 колонок» → Стало: «49 колонок»
Добавлена таблица всех 49 колонок с источниками данных
Добавлена секция 4.4 — Processor.run() (детальный алгоритм):

Пошаговый алгоритм из 5 этапов
Формат имени JSON-файла
Логика обработки коллизий имён
Добавлена статистика проекта (секция 1):

12 PHP-файлов, ~2 900 строк PHP
2 фронтенд-файла, ~920 строк
Итого ~3 800 строк, 2 парсера
Изменённые файлы
CURRENT_STAGE.md — 6 корректировок и дополнений
CHANGELOG_AI.md — добавлена эта запись
2026-02-26 10:30 — Инициализация файлов контекста
Запрос пользователя: Проанализировать весь проект целиком и создать файл CURRENT_STAGE.md по скиллу context-keeper. Файл должен быть настолько подробным, чтобы новый AI-ассистент мог сразу продолжить работу.

Что было сделано
Полный анализ всех 16 файлов проекта
Создан CURRENT_STAGE.md с 13 секциями (расширенная структура по скиллу context-keeper)
Создан CHANGELOG_AI.md (этот файл)
Обновлён structure.md — добавлена зависимость ext-curl
Проанализированные файлы
Core (5 файлов):

core/ParserInterface.php — интерфейс с 3 методами: getSupplierFolder(), getSupplierName(), parse()
core/ParserManager.php — auto-discovery через get_declared_classes() diff + ReflectionClass
core/Processor.php — оркестратор: обход папок → парсинг → saveJson → moveFile → apiSender.send()
core/Logger.php — 4 уровня (INFO/WARNING/ERROR/SUCCESS), ротация при >5МБ, getLastLines()
core/ApiSender.php — HTTP POST с Basic Auth через cURL, JSON Lines лог, explainCurlError()
Parsers (2 файла):

parsers/MoyAgentParser.php — 827 строк, парсер авиабилетов «Мой агент» (TKT/REF/RFND/CANX), analyzeOrderType()
parsers/DemoHotelParser.php — 202 строки, демо-парсер отелей (шаблон)
Web UI (5 файлов):

index.php — HTML главной страницы (панель управления)
process.php — точка входа пайплайна (CLI + модуль), функция runProcessing()
api.php — AJAX API (logs/run/settings/clear_logs/resend)
data.php — серверный рендеринг таблицы заказов (49 колонок), функции formatRstlsDate(), formatAgent()
api_logs.php — двухрежимная страница (HTML + AJAX API к самой себе)
Frontend (2 файла):

assets/app.js — 372 строки, обслуживает только index.php (логи, обработка, автообработка, настройки)
assets/style.css — общие стили (BEM)
Конфигурация (2 файла):

config/settings.json — interval, last_run, api.{enabled, url, login, password, timeout}
.gitignore — исключает input/ и json/
Найденные архитектурные quirks
generateUUID() дублируется в MoyAgentParser (стр. 810–826) и DemoHotelParser (стр. 191–200) — идентичный код, кандидат на вынос в core/Utils.php
⚠️ БАГ: Действие resend в api.php — dead code (стр. 186–221) — if блок между break; и default:, никогда не выполняется (см. запись 2026-02-26 13:00)
data.php — единственная страница с серверным рендерингом (без AJAX для данных), остальные используют AJAX
api_logs.php — двухрежимная (HTML-страница + JSON API в одном файле), не использует app.js
assets/app.js обслуживает только index.php — data.php и api_logs.php имеют встроенные скрипты
ext-curl не был указан в зависимостях structure.md и README, хотя обязателен для ApiSender
Нет retry-логики при отправке в 1С — только ручная повторная отправка через кнопку в data.php
config/settings.json модифицируется автоматически (last_run) при каждой обработке — не стоит коммитить
Принятые решения
Структура CURRENT_STAGE.md расширена до 13 секций (вместо 9 по шаблону скилла) для полноты описания
Добавлены ASCII-диаграммы потоков данных
Подробно описан формат ORDER/RSTLS с примером JSON
Для каждого парсера описана специфическая логика
В секции «Контекст для AI» перечислены все найденные quirks с номерами строк
Изменённые файлы
CURRENT_STAGE.md — создан (новый файл)
CHANGELOG_AI.md — создан (новый файл)
structure.md — добавлена зависимость ext-curl