<?php
$appVersion = include __DIR__ . '/config/version.php';
if (!is_string($appVersion) || $appVersion === '') {
    $appVersion = '?';
}

require_once __DIR__ . '/core/SettingsStore.php';
$settings = SettingsStore::load(__DIR__ . '/config/settings.json');
$refsLastImportLabel = !empty($settings['references']['last_import'])
    ? 'Справочники от ' . $settings['references']['last_import']
    : 'Справочники: не загружались';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Parser <?php echo htmlspecialchars($appVersion); ?> — Панель управления</title>
    <!-- Подключаем стили оформления -->
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <!-- ============================================ -->
    <!-- ШАПКА СТРАНИЦЫ                               -->
    <!-- ============================================ -->
    <header class="header header--compact">
        <div class="header__content header__content--wide">
            <div class="header__top">
                <div>
                    <h1 class="header__title">XML Parser <span class="header__version"><?php echo htmlspecialchars($appVersion); ?></span></h1>
                </div>
                <!-- Навигация между страницами -->
                <nav class="nav">
                    <a href="index.php" class="nav__link nav__link--active">Панель управления</a>
                    <a href="data.php" class="nav__link">Обработанные заказы</a>
                    <a href="api_logs.php" class="nav__link">Логи API</a>
                    <a href="setup.php" class="nav__link">Настройки</a>
                    <a href="test.php" class="nav__link">Тесты</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="main main--wide">
        <!-- ============================================ -->
        <!-- ПАНЕЛЬ УПРАВЛЕНИЯ                            -->
        <!-- Здесь можно настроить интервал обработки     -->
        <!-- и запустить обработку вручную                -->
        <!-- ============================================ -->
        <section class="panel">
            
            <div class="panel__controls">
                <!-- Блок настройки интервала -->
                <div class="control-group">
                    <label class="control-group__label" for="interval">
                        Интервал обработки (секунды):
                    </label>
                    <div class="control-group__input-row">
                        <input 
                            type="number" 
                            id="interval" 
                            class="control-group__input" 
                            min="10" 
                            max="86400" 
                            value="60"
                            title="Минимум 10 секунд, максимум 86400 (сутки)"
                        >
                        <button id="btn-save-interval" class="btn btn--secondary">
                            Сохранить
                        </button>
                    </div>
                </div>

                <!-- Кнопки действий -->
                <div class="control-group">
                    <div class="control-group__buttons">
                        <button id="btn-run" class="btn btn--primary">
                            ▶ Запустить обработку
                        </button>
                        <button id="btn-toggle-auto" class="btn btn--outline">
                            ⏱ Вкл. автообработку
                        </button>
                        <button id="btn-clear-logs" class="btn btn--danger">
                            🗑 Очистить логи
                        </button>
                    </div>
                </div>

                <!-- Дата импорта справочников + Setup, прижаты к правому краю -->
                <div class="control-group control-group--right">
                    <div class="control-group__buttons">
                        <span class="panel__refs-import"
                              title="Дата последнего импорта справочников (Setup → Загрузить справочники)"><?php
                            echo htmlspecialchars($refsLastImportLabel);
                        ?></span>
                        <a href="setup.php" class="btn btn--outline btn--icon"
                           title="Setup — загрузка справочников и отправка в 1С по поставщикам">
                            ⚙
                        </a>
                    </div>
                </div>
            </div>

            <!-- Строка статуса -->
            <div class="panel__status">
                <span id="status-text" class="status-badge status-badge--idle">
                    Ожидание
                </span>
                <span id="auto-status" class="status-badge status-badge--off">
                    Авто: выкл
                </span>
                <span id="last-run" class="panel__last-run"></span>
            </div>
        </section>

        <!-- ============================================ -->
        <!-- БЛОК ЛОГОВ: три окна сверху вниз               -->
        <!-- ============================================ -->
        <section class="logs">
            <div class="logs__header">
                <h2 class="logs__title">Журнал событий</h2>
                <button id="btn-refresh-logs" class="btn btn--small btn--outline">
                    ↻ Обновить
                </button>
            </div>
            <div class="logs__split logs__split--column">
                <div class="logs__pane logs__pane--files">
                    <div class="logs__pane-title">Обработка файлов</div>
                    <div id="logs-files" class="logs__container">
                        <p class="logs__placeholder">Загрузка логов...</p>
                    </div>
                </div>
                <div class="logs__pane logs__pane--runs">
                    <div class="logs__pane-title">История запусков</div>
                    <div id="logs-runs" class="logs__container logs__container--compact">
                        <p class="logs__placeholder">Загрузка логов...</p>
                    </div>
                </div>
                <div class="logs__pane logs__pane--service">
                    <div class="logs__pane-title">Служебные</div>
                    <div id="logs-service" class="logs__container logs__container--service">
                        <p class="logs__placeholder">Загрузка логов...</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- ============================================ -->
    <!-- ПОДВАЛ СТРАНИЦЫ                              -->
    <!-- ============================================ -->
    <footer class="footer">
        <p>XML Parser v5 — Система обработки файлов поставщиков by Denis Kuritsyn · <a href="mailto:denis.kuritsyn@rstls.ru">denis.kuritsyn@rstls.ru</a></p>
    </footer>

    <!-- Подключаем скрипт логики интерфейса -->
    <script src="assets/app.js"></script>
</body>
</html>
