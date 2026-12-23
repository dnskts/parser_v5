<?php
/**
 * ============================================================
 * СТРАНИЦА НАСТРОЕК (SETUP)
 * ============================================================
 * Закрыта простым паролем из config/settings.json (setup.password).
 * Это первый уровень защиты: чтобы сотрудники не заходили сюда
 * случайно. Полноценной авторизации в системе нет.
 *
 * Что здесь есть:
 * 1. Загрузка справочников из выгрузки 1С (references/import/)
 * 2. Три независимых блока по поставщикам:
 *    обработка XML из папки, обмен через API, отправка в 1С
 *    (продажи / возвраты / обмены).
 *
 * Список поставщиков приходит от ParserManager, поэтому новый
 * парсер появляется на странице сам, без правок настроек.
 * ============================================================
 */

session_start();

$appVersion = include __DIR__ . '/config/version.php';
if (!is_string($appVersion) || $appVersion === '') {
    $appVersion = '?';
}

// Читаем настройки, чтобы взять пароль и дату импорта справочников
require_once __DIR__ . '/core/SettingsStore.php';
$configFile = __DIR__ . '/config/settings.json';
$settings = SettingsStore::load($configFile);

$setupConfig = (isset($settings['setup']) && is_array($settings['setup']))
    ? $settings['setup']
    : array();
$setupPassword = isset($setupConfig['password']) ? (string)$setupConfig['password'] : '';

$refsLastImportLabel = !empty($settings['references']['last_import'])
    ? $settings['references']['last_import']
    : 'не загружались';

// Выход из настроек
if (isset($_GET['logout'])) {
    unset($_SESSION['setup_auth']);
    header('Location: setup.php');
    exit;
}

// Вход по паролю. После успеха — редирект, чтобы пароль не остался
// в форме и повторное обновление страницы его не отправляло заново
$loginError = '';
if (isset($_POST['setup_password'])) {
    if ($setupPassword === '') {
        $loginError = 'Пароль не задан в config/settings.json (setup.password)';
    } elseif ((string)$_POST['setup_password'] === $setupPassword) {
        $_SESSION['setup_auth'] = true;
        header('Location: setup.php');
        exit;
    } else {
        $loginError = 'Неверный пароль';
    }
}

$isAuthorized = !empty($_SESSION['setup_auth']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Parser <?php echo htmlspecialchars($appVersion); ?> — Setup</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="header header--compact">
        <div class="header__content header__content--wide">
            <div class="header__top">
                <div>
                    <h1 class="header__title">XML Parser <span class="header__version"><?php echo htmlspecialchars($appVersion); ?></span></h1>
                </div>
                <div class="header__right">
                    <nav class="nav">
                        <a href="index.php" class="nav__link">Панель управления</a>
                        <a href="data.php" class="nav__link">Обработанные заказы</a>
                        <a href="api_logs.php" class="nav__link">Логи API</a>
                        <a href="test.php" class="nav__link">Тесты</a>
                    </nav>
                    <a href="setup.php" class="nav__gear nav__gear--active" title="Настройки" aria-label="Настройки">⚙</a>
                </div>
            </div>
        </div>
    </header>

    <main class="main main--wide">
<?php if (!$isAuthorized): ?>
        <!-- ============================================ -->
        <!-- ВХОД В НАСТРОЙКИ                             -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <h2 class="panel__title panel__title--inline">Настройки защищены паролем</h2>
                </div>
            </div>
            <form class="setup__login" method="post" action="setup.php">
                <label class="control-group__label" for="setup_password">Пароль:</label>
                <input type="password" id="setup_password" name="setup_password"
                       class="control-group__input" autocomplete="current-password" autofocus>
                <?php if ($loginError !== ''): ?>
                    <span class="setup__error"><?php echo htmlspecialchars($loginError); ?></span>
                <?php endif; ?>
                <div class="control-group__buttons">
                    <button type="submit" class="btn btn--primary">Войти</button>
                    <a href="index.php" class="btn btn--outline">Назад</a>
                </div>
            </form>
        </section>
<?php else: ?>
        <!-- ============================================ -->
        <!-- СПРАВОЧНИКИ                                  -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <div class="panel__title-text">
                        <h2 class="panel__title panel__title--inline">Справочники</h2>
                        <span id="refs-last-import" class="panel__count"
                              title="Дата последнего импорта справочников">
                            Последний импорт: <?php echo htmlspecialchars($refsLastImportLabel); ?>
                        </span>
                    </div>
                </div>
                <div class="panel__title-actions">
                    <a href="setup.php?logout=1" class="btn btn--small btn--outline">Выйти из настроек</a>
                </div>
            </div>
            <p class="setup__hint">
                Справочники: выберите несколько .txt выгрузки 1С с диска <strong>или</strong>
                заранее положите их в <code>references/import/</code> на сервере
                (для крупных файлов вроде Контрагенты.txt) и нажмите кнопку без выбора файлов.
                Лимиты PHP upload: <?php echo htmlspecialchars(ini_get('upload_max_filesize')); ?>,
                post: <?php echo htmlspecialchars(ini_get('post_max_size')); ?>.
            </p>
            <p class="setup__hint">
                «Скачать данные» — справочники, settings, json/json_api и последние 100 файлов input
                (для повседневной отладки на ПК). «Полный клон» — то же плюс весь input и все логи
                (может быть большим, в XML есть персональные данные). Распаковать ZIP в корень parser_v5.
            </p>
            <div class="control-group__buttons">
                <input type="file" id="refs-files" class="setup__file-input"
                       multiple accept=".txt,text/plain" style="display:none">
                <button id="btn-import-refs" class="btn btn--secondary"
                        title="Выбрать .txt с диска или импортировать из references/import/">
                    📚 Загрузить справочники
                </button>
                <button id="btn-import-refs-folder" class="btn btn--outline"
                        title="Импорт только из references/import/ без выбора файлов">
                    Из папки на сервере
                </button>
                <a id="btn-export-data" class="btn btn--outline"
                   href="api.php?action=setup_export_data&amp;mode=data"
                   title="ZIP: refs, settings, json, последние 100 input">
                    Скачать данные (ZIP)
                </a>
                <a id="btn-export-full" class="btn btn--outline"
                   href="api.php?action=setup_export_data&amp;mode=full"
                   title="ZIP: всё из «Данных» + весь input + logs">
                    Полный клон (ZIP)
                </a>
            </div>
        </section>

        <!-- ============================================ -->
        <!-- ДИАГНОСТИКА СЕТИ И ПРАВ                      -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <h2 class="panel__title panel__title--inline">Диагностика</h2>
                </div>
            </div>
            <p class="setup__hint">
                Проверка доступности 1С, SFTP и SmartTravel и права записи в рабочие папки.
                Заказ в 1С не отправляется, файлы с серверов не скачиваются.
            </p>
            <div class="control-group__buttons">
                <button id="btn-diagnostics" class="btn btn--secondary" type="button">
                    Проверить
                </button>
            </div>
            <ul id="diag-results" class="diag-list"></ul>
        </section>

        <!-- ============================================ -->
        <!-- ОБРАБОТКА XML-ФАЙЛОВ ИЗ ПАПКИ                -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <h2 class="panel__title panel__title--inline">Обработка XML-файлов из папки</h2>
                </div>
            </div>
            <p class="setup__hint">
                Разбор файлов, которые уже лежат в input/поставщик/.
                Снятая галка — файлы остаются в папке и не обрабатываются.
                Обмен через API и отправка в 1С этой галкой не управляются.
            </p>
            <div id="setup-xml" class="setup__grid">
                <p class="logs__placeholder">Загрузка настроек...</p>
            </div>
        </section>

        <!-- ============================================ -->
        <!-- ОБМЕН ЧЕРЕЗ API                              -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <h2 class="panel__title panel__title--inline">Обмен через API</h2>
                </div>
            </div>
            <p class="setup__hint">
                Внешние запросы к поставщику: SFTP, PULL API и входящие webhook.
                Снятая галка — парсер не обращается к поставщику и не принимает его данные.
                Файлы, которые уже лежат в папке, обрабатываются отдельно.
            </p>
            <div id="setup-api" class="setup__grid">
                <p class="logs__placeholder">Загрузка настроек...</p>
            </div>
        </section>

        <!-- ============================================ -->
        <!-- ОТПРАВКА В 1С                                -->
        <!-- ============================================ -->
        <section class="panel panel--compact">
            <div class="panel__title-row">
                <div class="panel__title-group">
                    <h2 class="panel__title panel__title--inline">Отправка в 1С</h2>
                </div>
            </div>
            <p class="setup__hint">
                Продажи, возвраты и обмены по каждому поставщику.
                Снятая галка типа услуги — заказы этого типа в 1С не отправляются, разбор файлов продолжается.
                Пропущенные отправки видны в логах API.
            </p>
            <div id="setup-suppliers" class="setup__grid">
                <p class="logs__placeholder">Загрузка настроек...</p>
            </div>
            <div class="control-group__buttons">
                <button id="btn-setup-save" class="btn btn--primary">Сохранить</button>
            </div>
        </section>

        <div class="panel__status">
            <span id="setup-status" class="status-badge status-badge--idle">Ожидание</span>
        </div>

        <!-- ============================================ -->
        <!-- ЖУРНАЛ НАСТРОЕК                              -->
        <!-- ============================================ -->
        <section class="logs">
            <div class="logs__header">
                <h2 class="logs__title">Журнал настроек</h2>
                <button id="btn-refresh-logs" class="btn btn--small btn--outline">
                    ↻ Обновить
                </button>
            </div>
            <div id="setup-logs" class="logs__container logs__container--compact">
                <p class="logs__placeholder">Загрузка логов...</p>
            </div>
        </section>
<?php endif; ?>
    </main>

    <footer class="footer">
        <p>XML Parser v5 — Система обработки файлов поставщиков by Denis Kuritsyn · <a href="mailto:denis.kuritsyn@rstls.ru">denis.kuritsyn@rstls.ru</a></p>
    </footer>

<?php if ($isAuthorized): ?>
    <script>
    (function() {
        'use strict';

        var statusEl = document.getElementById('setup-status');
        var xmlEl = document.getElementById('setup-xml');
        var apiEl = document.getElementById('setup-api');
        var suppliersEl = document.getElementById('setup-suppliers');
        var btnSave = document.getElementById('btn-setup-save');
        var btnImportRefs = document.getElementById('btn-import-refs');
        var btnImportRefsFolder = document.getElementById('btn-import-refs-folder');
        var refsFilesInput = document.getElementById('refs-files');
        var btnDiagnostics = document.getElementById('btn-diagnostics');
        var diagResultsEl = document.getElementById('diag-results');
        var refsLabel = document.getElementById('refs-last-import');
        var logsEl = document.getElementById('setup-logs');
        var btnRefreshLogs = document.getElementById('btn-refresh-logs');

        /** Типы услуг: ключ -> подпись. Приходят от сервера (SendPolicy) */
        var typeLabels = {};

        /** Сколько строк журнала тянуть за один запрос */
        var logsPageSize = 60;

        /** Уже показанные строки — защита от дублей при опросе */
        var knownLogLines = {};
        var logsLoadedCount = 0;
        var logsHasMore = true;
        var logsLoading = false;
        var logsLoadingOlder = false;
        var logsTimer = null;

        /**
         * Строка статуса внизу страницы.
         *
         * @param {string} type — idle, running, success, error
         * @param {string} text — текст сообщения
         */
        function setStatus(type, text) {
            statusEl.className = 'status-badge status-badge--' + type;
            statusEl.textContent = text;
        }

        // ---------------------------------------------------
        // ЖУРНАЛ НАСТРОЕК
        // ---------------------------------------------------

        /**
         * CSS-класс строки журнала по её уровню.
         *
         * @param {string} line — строка лога
         * @returns {string}
         */
        function getLogLineClass(line) {
            if (line.indexOf('[ERROR]') !== -1)   return 'log-line--error';
            if (line.indexOf('[WARNING]') !== -1) return 'log-line--warning';
            // история изменения галок — своим цветом
            if (line.indexOf('Setup: ') !== -1)   return 'log-line--setup';
            if (line.indexOf('[SUCCESS]') !== -1) return 'log-line--success';
            return 'log-line--info';
        }

        function createLogLineEl(line) {
            var div = document.createElement('div');
            div.className = 'log-line ' + getLogLineClass(line);
            div.textContent = line;
            return div;
        }

        function removeLogsPlaceholder() {
            var ph = logsEl.querySelector('.logs__placeholder');
            if (ph) {
                logsEl.innerHTML = '';
            }
        }

        function showLogsMessage(text) {
            logsEl.innerHTML = '';
            var p = document.createElement('p');
            p.className = 'logs__placeholder';
            p.textContent = text;
            logsEl.appendChild(p);
        }

        function resetLogs() {
            logsEl.innerHTML = '';
            knownLogLines = {};
            logsLoadedCount = 0;
            logsHasMore = true;
        }

        /**
         * Добавляет строку в конец окна (новые записи).
         *
         * @param {string} line
         * @returns {boolean} — false, если строка уже показана
         */
        function appendLogLine(line) {
            if (knownLogLines[line]) {
                return false;
            }
            knownLogLines[line] = 1;
            removeLogsPlaceholder();
            logsEl.appendChild(createLogLineEl(line));
            return true;
        }

        /**
         * Добавляет строку в начало окна (история при прокрутке вверх).
         *
         * @param {string} line
         * @returns {boolean} — false, если строка уже показана
         */
        function prependLogLine(line) {
            if (knownLogLines[line]) {
                return false;
            }
            knownLogLines[line] = 1;
            removeLogsPlaceholder();
            if (logsEl.firstChild) {
                logsEl.insertBefore(createLogLineEl(line), logsEl.firstChild);
            } else {
                logsEl.appendChild(createLogLineEl(line));
            }
            return true;
        }

        function isNearBottom() {
            return (logsEl.scrollHeight - logsEl.scrollTop - logsEl.clientHeight) < 40;
        }

        /** Останавливает опрос (например, после истечения сессии). */
        function stopLogPoll() {
            if (logsTimer) {
                clearInterval(logsTimer);
                logsTimer = null;
            }
        }

        /**
         * Загрузка журнала: при fullReset — заново, иначе добавляет только новые строки.
         *
         * @param {boolean} fullReset
         */
        function loadLogs(fullReset) {
            if (logsLoading) {
                return;
            }
            logsLoading = true;

            if (fullReset) {
                resetLogs();
            }

            fetch('api.php?action=setup_logs&offset=0&limit=' + logsPageSize)
                .then(function(response) {
                    if (response.status === 403) {
                        stopLogPoll();
                        showLogsMessage('Сессия истекла — войдите на странице Setup заново');
                        return null;
                    }
                    return response.json();
                })
                .then(function(data) {
                    if (!data || data.status !== 'ok') {
                        return;
                    }
                    if (!data.logs || data.logs.length === 0) {
                        if (logsLoadedCount === 0) {
                            showLogsMessage('Событий по настройкам пока нет');
                        }
                        return;
                    }

                    if (fullReset || logsLoadedCount === 0) {
                        resetLogs();
                        for (var i = 0; i < data.logs.length; i++) {
                            appendLogLine(data.logs[i]);
                        }
                        // считаем строки, отданные сервером, а не добавленные:
                        // одинаковые строки схлопываются, а offset на сервере
                        // считает все подходящие строки
                        logsLoadedCount = data.logs.length;
                        logsHasMore = !!data.has_more;
                        logsEl.scrollTop = logsEl.scrollHeight;
                        return;
                    }

                    // опрос: добавляем только новые строки в хвосте
                    var stick = isNearBottom();
                    var added = 0;
                    for (var j = 0; j < data.logs.length; j++) {
                        if (appendLogLine(data.logs[j])) {
                            added++;
                        }
                    }
                    if (added > 0 && stick) {
                        logsEl.scrollTop = logsEl.scrollHeight;
                    }
                })
                .catch(function(error) {
                    console.error('Ошибка загрузки журнала:', error);
                })
                .finally(function() {
                    logsLoading = false;
                });
        }

        /** Подгружает более старые записи при прокрутке вверх. */
        function loadOlderLogs() {
            // свой флаг: опрос новых строк не должен блокировать историю
            if (logsLoadingOlder || !logsHasMore || logsLoadedCount === 0) {
                return;
            }
            logsLoadingOlder = true;

            var heightBefore = logsEl.scrollHeight;

            fetch('api.php?action=setup_logs&offset=' + logsLoadedCount + '&limit=' + logsPageSize)
                .then(function(response) {
                    if (response.status === 403) {
                        stopLogPoll();
                        return null;
                    }
                    return response.json();
                })
                .then(function(data) {
                    if (!data || data.status !== 'ok' || !data.logs || data.logs.length === 0) {
                        logsHasMore = false;
                        return;
                    }

                    // строки приходят в хронологическом порядке — вставляем с конца
                    for (var i = data.logs.length - 1; i >= 0; i--) {
                        prependLogLine(data.logs[i]);
                    }
                    logsLoadedCount += data.logs.length;
                    logsHasMore = !!data.has_more;

                    // сохраняем позицию прокрутки, чтобы окно не «прыгало»
                    logsEl.scrollTop = logsEl.scrollHeight - heightBefore;
                })
                .catch(function(error) {
                    console.error('Ошибка загрузки истории журнала:', error);
                })
                .finally(function() {
                    logsLoadingOlder = false;
                });
        }

        function onLogScroll() {
            if (logsEl.scrollTop <= 8) {
                loadOlderLogs();
            }
        }

        /**
         * Карточка поставщика: название и папка.
         *
         * @param {Object} supplier
         * @returns {HTMLElement}
         */
        function createSupplierCard(supplier) {
            var card = document.createElement('div');
            card.className = 'setup__card';
            card.setAttribute('data-folder', supplier.folder);

            var title = document.createElement('div');
            title.className = 'setup__card-title';
            title.textContent = supplier.name || supplier.folder;
            card.appendChild(title);

            var folder = document.createElement('div');
            folder.className = 'setup__folder';
            folder.textContent = supplier.folder;
            card.appendChild(folder);

            return card;
        }

        /**
         * Галка в карточке поставщика.
         *
         * @param {string} type — ключ флага
         * @param {string} labelText
         * @param {boolean} checked
         * @returns {HTMLElement}
         */
        function createFlagLabel(type, labelText, checked) {
            var label = document.createElement('label');
            label.className = 'setup__flag';

            var checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.setAttribute('data-type', type);
            checkbox.checked = checked;

            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(labelText));
            return label;
        }

        /**
         * Рисует три независимых блока: XML из папки, обмен через API, отправка в 1С.
         *
         * @param {Array} suppliers — folder, name, flags
         */
        function renderSuppliers(suppliers) {
            xmlEl.innerHTML = '';
            apiEl.innerHTML = '';
            suppliersEl.innerHTML = '';

            if (!suppliers || !suppliers.length) {
                var empty = '<p class="logs__placeholder">Парсеры не найдены</p>';
                xmlEl.innerHTML = empty;
                apiEl.innerHTML = empty;
                suppliersEl.innerHTML = empty;
                return;
            }

            for (var i = 0; i < suppliers.length; i++) {
                var supplier = suppliers[i];
                var flags = supplier.flags || {};

                var xmlCard = createSupplierCard(supplier);
                xmlCard.appendChild(createFlagLabel(
                    'xml_enabled',
                    'Обрабатывать файлы из папки',
                    flags.xml_enabled !== false
                ));
                xmlEl.appendChild(xmlCard);

                var apiCard = createSupplierCard(supplier);
                apiCard.appendChild(createFlagLabel(
                    'enabled',
                    'Обмен через API',
                    flags.enabled !== false
                ));
                apiEl.appendChild(apiCard);

                var sendCard = createSupplierCard(supplier);
                var sendFlags = document.createElement('div');
                sendFlags.className = 'setup__flags';

                for (var key in typeLabels) {
                    if (!typeLabels.hasOwnProperty(key)) {
                        continue;
                    }
                    sendFlags.appendChild(createFlagLabel(
                        key,
                        typeLabels[key],
                        flags[key] !== false
                    ));
                }

                sendCard.appendChild(sendFlags);
                suppliersEl.appendChild(sendCard);
            }
        }

        /**
         * Собирает галки из одного блока карточек.
         *
         * @param {HTMLElement} container
         * @param {Object} result — folder -> flags
         */
        function collectFromContainer(container, result) {
            var cards = container.getElementsByClassName('setup__card');

            for (var i = 0; i < cards.length; i++) {
                var folder = cards[i].getAttribute('data-folder');
                if (!result[folder]) {
                    result[folder] = {};
                }
                var boxes = cards[i].getElementsByTagName('input');

                for (var j = 0; j < boxes.length; j++) {
                    var type = boxes[j].getAttribute('data-type');
                    if (type) {
                        result[folder][type] = boxes[j].checked;
                    }
                }
            }
        }

        /**
         * Собирает состояние галок со страницы для отправки на сервер.
         *
         * @returns {Object} — folder -> { xml_enabled, enabled, sale, refund, exchange }
         */
        function collectSuppliers() {
            var result = {};
            collectFromContainer(xmlEl, result);
            collectFromContainer(apiEl, result);
            collectFromContainer(suppliersEl, result);
            return result;
        }

        /**
         * Обрабатывает ответ setup_get / setup_save.
         *
         * @param {Object} data — ответ сервера
         */
        function applySetupData(data) {
            if (!data || data.status !== 'ok') {
                setStatus('error', (data && data.message) ? data.message : 'Не удалось получить настройки');
                return;
            }
            typeLabels = data.types || {};
            renderSuppliers(data.suppliers);
        }

        /** Загружает поставщиков и их галки. */
        function loadSetup() {
            setStatus('running', 'Загрузка настроек...');

            fetch('api.php?action=setup_get')
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    applySetupData(data);
                    if (data && data.status === 'ok') {
                        setStatus('idle', 'Ожидание');
                    }
                })
                .catch(function(error) {
                    setStatus('error', 'Ошибка связи с сервером');
                    console.error('Ошибка загрузки настроек:', error);
                });
        }

        /** Сохраняет галки в config/settings.local.json. */
        function saveSetup() {
            btnSave.disabled = true;
            setStatus('running', 'Сохранение...');

            fetch('api.php?action=setup_save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ suppliers: collectSuppliers() })
            })
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    applySetupData(data);
                    if (data && data.status === 'ok') {
                        setStatus('success', data.message || 'Настройки сохранены');
                    }
                })
                .catch(function(error) {
                    setStatus('error', 'Ошибка связи с сервером');
                    console.error('Ошибка сохранения настроек:', error);
                })
                .finally(function() {
                    btnSave.disabled = false;
                    loadLogs(false);
                });
        }

        /**
         * Импорт справочников: с диска (FormData) или из references/import/ (пустой POST).
         * После успеха сервер удаляет *.txt из import/.
         *
         * @param {FileList|null} fileList
         */
        function importReferences(fileList) {
            btnImportRefs.disabled = true;
            if (btnImportRefsFolder) {
                btnImportRefsFolder.disabled = true;
            }

            var opts = { method: 'POST' };
            var n = fileList && fileList.length ? fileList.length : 0;
            if (n > 0) {
                var fd = new FormData();
                for (var i = 0; i < n; i++) {
                    fd.append('files[]', fileList[i]);
                }
                opts.body = fd;
                setStatus('running', 'Загрузка справочников с диска (' + n + ')…');
            } else {
                setStatus('running', 'Импорт из references/import/…');
            }

            fetch('api.php?action=import_references', opts)
                .then(function(response) {
                    return response.text().then(function(text) {
                        var data = null;
                        try {
                            data = text ? JSON.parse(text) : null;
                        } catch (e) {
                            data = null;
                        }
                        return { httpStatus: response.status, ok: response.ok, data: data, raw: text };
                    });
                })
                .then(function(result) {
                    if (!result.ok) {
                        var hint = '';
                        if (result.data && result.data.message) {
                            hint = result.data.message;
                        } else if (result.raw) {
                            hint = result.raw.replace(/\s+/g, ' ').substring(0, 180);
                        }
                        setStatus(
                            'error',
                            'Ошибка HTTP ' + result.httpStatus
                                + (hint ? ': ' + hint : ' (часто таймаут прокси / лимит upload)')
                        );
                        return;
                    }
                    if (!result.data) {
                        setStatus('error', 'Сервер вернул не-JSON (HTTP ' + result.httpStatus + ')');
                        return;
                    }
                    if (result.data.status === 'ok') {
                        setStatus('success', result.data.message || 'Справочники обновлены');
                        if (result.data.last_import) {
                            refsLabel.textContent = 'Последний импорт: ' + result.data.last_import;
                        }
                    } else {
                        setStatus('error', result.data.message || 'Ошибка загрузки справочников');
                    }
                })
                .catch(function(error) {
                    setStatus('error', 'Ошибка связи с сервером: ' + (error && error.message ? error.message : error));
                    console.error('Ошибка загрузки справочников:', error);
                })
                .finally(function() {
                    btnImportRefs.disabled = false;
                    if (btnImportRefsFolder) {
                        btnImportRefsFolder.disabled = false;
                    }
                    if (refsFilesInput) {
                        refsFilesInput.value = '';
                    }
                    loadLogs(false);
                });
        }

        /**
         * Сеть и права записи. Не запускается сама — только по кнопке.
         */
        function renderDiagnostics(checks) {
            diagResultsEl.innerHTML = '';
            if (!checks || !checks.length) {
                return;
            }
            for (var i = 0; i < checks.length; i++) {
                var check = checks[i];
                var li = document.createElement('li');
                var status = check.status || 'fail';
                li.className = 'diag-row diag-row--' + status;
                var label = status === 'ok' ? 'OK' : (status === 'skip' ? 'SKIP' : 'FAIL');
                li.textContent = label + '  ' + (check.title || '')
                    + '  ' + (check.ms || 0) + ' мс  —  ' + (check.message || '');
                diagResultsEl.appendChild(li);
            }
        }

        function runDiagnostics() {
            btnDiagnostics.disabled = true;
            setStatus('running', 'Диагностика…');
            diagResultsEl.innerHTML = '';

            fetch('api.php?action=setup_diagnostics')
                .then(function(response) {
                    return response.json().then(function(data) {
                        return { httpStatus: response.status, data: data };
                    });
                })
                .then(function(result) {
                    var data = result.data;
                    if (result.httpStatus === 403) {
                        setStatus('error', (data && data.message) ? data.message : 'Нужно войти заново');
                        return;
                    }
                    if (!data || data.status !== 'ok') {
                        setStatus('error', (data && data.message) ? data.message : 'Диагностика не выполнена');
                        return;
                    }
                    renderDiagnostics(data.checks);
                    var fail = data.fail || 0;
                    var text = 'Диагностика: ' + (data.ok || 0) + ' OK, ' + fail + ' FAIL';
                    if (data.skip) {
                        text += ', ' + data.skip + ' SKIP';
                    }
                    setStatus(fail > 0 ? 'error' : 'success', text);
                    loadLogs(false);
                })
                .catch(function(error) {
                    setStatus('error', 'Ошибка связи с сервером');
                    console.error('Ошибка диагностики:', error);
                })
                .finally(function() {
                    btnDiagnostics.disabled = false;
                });
        }

        btnSave.addEventListener('click', saveSetup);
        btnImportRefs.addEventListener('click', function() {
            if (refsFilesInput) {
                refsFilesInput.click();
            }
        });
        if (refsFilesInput) {
            refsFilesInput.addEventListener('change', function() {
                if (refsFilesInput.files && refsFilesInput.files.length > 0) {
                    importReferences(refsFilesInput.files);
                }
            });
        }
        if (btnImportRefsFolder) {
            btnImportRefsFolder.addEventListener('click', function() {
                importReferences(null);
            });
        }
        btnDiagnostics.addEventListener('click', runDiagnostics);
        btnRefreshLogs.addEventListener('click', function() { loadLogs(true); });
        logsEl.addEventListener('scroll', onLogScroll);

        loadSetup();
        loadLogs(true);
        logsTimer = setInterval(function() { loadLogs(false); }, 3000);
    })();
    </script>
<?php endif; ?>
</body>
</html>
