<?php
/**
 * Страница журнала внешних обращений: 1С и поставщики.
 * Внутренние вызовы api.php сюда не пишутся.
 */

require_once __DIR__ . '/core/ApiSender.php';
require_once __DIR__ . '/core/SettingsStore.php';
require_once __DIR__ . '/core/ExternalLog.php';
require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/ParserManager.php';

$appVersion = include __DIR__ . '/config/version.php';
if (!is_string($appVersion) || $appVersion === '') {
    $appVersion = '?';
}

$configFile = __DIR__ . '/config/settings.json';
$settings = SettingsStore::load($configFile);
$apiConfig = isset($settings['api']) ? $settings['api'] : array();
$externalLog = ExternalLog::createDefault();

/**
 * Имена поставщиков из автообнаружения парсеров.
 *
 * @return array folder => name
 */
/**
 * Карта галок: пустой список превращаем в объект, чтобы JSON не стал [].
 *
 * @param mixed $raw
 * @return array
 */
function apiLogsPrefMap($raw)
{
    if (!is_array($raw) || empty($raw)) {
        return array();
    }
    $keys = array_keys($raw);
    $isList = ($keys === range(0, count($raw) - 1));
    if ($isList) {
        return array();
    }
    $out = array();
    foreach ($raw as $key => $val) {
        $out[(string)$key] = !empty($val);
    }
    return $out;
}

function apiLogsParserNames()
{
    $logger = new Logger(__DIR__ . '/logs/app.log');
    $pm = new ParserManager(__DIR__ . '/parsers', $logger);
    $names = array();
    foreach ($pm->getAllParsers() as $folder => $parser) {
        $names[$folder] = $parser->getSupplierName();
    }
    return $names;
}

// AJAX-запросы
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['action'] === 'get_logs') {
        $parserNames = apiLogsParserNames();
        $entries = $externalLog->getDisplayEntries(500);
        foreach ($entries as $i => $entry) {
            $peer = isset($entry['peer']) ? (string)$entry['peer'] : '';
            if ($peer !== '' && isset($parserNames[$peer])) {
                $entries[$i]['peer_name'] = $parserNames[$peer];
            }
            $peerName = isset($entries[$i]['peer_name']) ? (string)$entries[$i]['peer_name'] : $peer;
            $direction = isset($entries[$i]['direction']) ? (string)$entries[$i]['direction'] : 'out';
            $parties = $externalLog->labelParties($direction, $peerName);
            $entries[$i]['sender_label'] = $parties['sender'];
            $entries[$i]['receiver_label'] = $parties['receiver'];
        }
        $filters = $externalLog->collectFilters($entries, $parserNames);
        echo json_encode(array(
            'success' => true,
            'entries' => $entries,
            'filters' => $filters
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['action'] === 'clear_logs') {
        $externalLog->clear();
        echo json_encode(array('success' => true, 'message' => 'Логи очищены'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['action'] === 'get_settings') {
        echo json_encode(array(
            'success' => true,
            'enabled' => isset($apiConfig['enabled']) ? (bool)$apiConfig['enabled'] : false,
            'url'     => isset($apiConfig['url']) ? $apiConfig['url'] : '',
            'prefs'   => array(
                'peers' => (object)apiLogsPrefMap(isset($settings['api_logs_peers']) ? $settings['api_logs_peers'] : array()),
                'operations' => (object)apiLogsPrefMap(isset($settings['api_logs_operations']) ? $settings['api_logs_operations'] : array()),
                'columns' => (object)apiLogsPrefMap(isset($settings['api_logs_columns']) ? $settings['api_logs_columns'] : array())
            )
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['action'] === 'save_prefs') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            http_response_code(400);
            echo json_encode(array('success' => false, 'message' => 'Неверный формат'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $patch = array();
        if (isset($input['peers']) && is_array($input['peers'])) {
            $patch['api_logs_peers'] = apiLogsPrefMap($input['peers']);
        }
        if (isset($input['operations']) && is_array($input['operations'])) {
            $patch['api_logs_operations'] = apiLogsPrefMap($input['operations']);
        }
        if (isset($input['columns']) && is_array($input['columns'])) {
            $patch['api_logs_columns'] = apiLogsPrefMap($input['columns']);
        }
        if (empty($patch) || !SettingsStore::saveLocalPatch($configFile, $patch)) {
            http_response_code(500);
            echo json_encode(array('success' => false, 'message' => 'Не удалось сохранить галки'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(array('success' => false, 'message' => 'Неизвестное действие'), JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Parser <?php echo htmlspecialchars($appVersion); ?> — Логи API</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .api-status{display:flex;align-items:center;gap:16px;margin-bottom:20px;padding:3px 16px;border-radius:8px;font-size:14px}
        .api-status--on{background:#e8f5e9;border:1px solid #4caf50;color:#2e7d32}
        .api-status--off{background:#fff3e0;border:1px solid #ff9800;color:#e65100}
        .api-status__dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
        .api-status--on .api-status__dot{background:#4caf50}
        .api-status--off .api-status__dot{background:#ff9800}
        .api-controls{display:flex;align-items:center;gap:12px;margin-bottom:12px}
        .api-count{color:#64748b;font-size:13px}
        .api-filters{margin:0 0 12px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc}
        .api-filters__group{margin:0 0 8px}
        .api-filters__group:last-child{margin-bottom:0}
        .api-filters__title{font-size:12px;color:#64748b;margin:0 0 6px}
        .api-filters__list{display:flex;flex-wrap:wrap;gap:8px 14px}
        .api-filters label{display:inline-flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;user-select:none}
        .api-wrap{max-height:calc(100vh - 380px);overflow:auto;border:1px solid #e2e8f0;border-radius:8px}
        .api-tbl{width:100%;border-collapse:collapse;font-size:13px}
        .api-tbl th{position:sticky;top:0;background:#1e293b;color:#fff;padding:8px 12px;text-align:left;font-weight:500;white-space:nowrap}
        .api-tbl td{padding:6px 12px;border-bottom:1px solid #e2e8f0;vertical-align:top}
        .api-tbl tr:hover{background:#f8fafc}
        .api-tbl tr.api-row--done .api-badge--error{background:#d1d5db;color:#4b5563}
        .api-done{white-space:nowrap;text-align:center}
        .api-done label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-size:12px;user-select:none}
        .api-done input{cursor:pointer}
        .api-badge{display:inline-block;padding:2px 8px;border-radius:4px;font-weight:600;font-size:11px}
        .api-badge--ok{background:#e8f5e9;color:#2e7d32}
        .api-badge--error{background:#ffebee;color:#c62828}
        .api-badge--skip{background:#fff3e0;color:#e65100}
        .api-badge--send{background:#e3f2fd;color:#1565c0}
        .api-http{font-family:monospace;font-weight:600}
        .api-http--ok{color:#2e7d32}
        .api-http--err{color:#c62828}
        .api-msg{max-width:360px;word-wrap:break-word;line-height:1.4}
        .api-file{max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;color:#64748b}
        .api-tech,.api-resp{max-width:280px;max-height:48px;overflow:hidden;text-overflow:ellipsis;font-size:11px;font-family:monospace;color:#64748b;cursor:pointer}
        .api-tech:hover,.api-resp:hover,.api-tech.api-cell--open,.api-resp.api-cell--open{max-height:none;overflow:visible;white-space:normal;background:#f1f5f9}
        .api-empty{text-align:center;padding:40px;color:#94a3b8;font-size:15px}
        .api-col--hidden{display:none}
    </style>
</head>
<body>
    <header class="header header--compact">
        <div class="header__content header__content--wide">
            <div class="header__top">
                <div>
                    <h1 class="header__title">XML Parser <span class="header__version"><?php echo htmlspecialchars($appVersion); ?></span></h1>
                    <p class="header__subtitle">Внешние обращения: 1С и поставщики</p>
                </div>
                <div class="header__right">
                    <nav class="nav">
                        <a href="index.php" class="nav__link">Панель управления</a>
                        <a href="data.php" class="nav__link">Обработанные заказы</a>
                        <a href="api_logs.php" class="nav__link nav__link--active">Логи API</a>
                        <a href="test.php" class="nav__link">Тесты</a>
                    </nav>
                    <a href="setup.php" class="nav__gear" title="Настройки" aria-label="Настройки">⚙</a>
                </div>
            </div>
        </div>
    </header>

    <main class="main main--wide">
        <section class="panel">
            <div id="api-status" class="api-status api-status--off">
                <div class="api-status__dot"></div>
                <span id="api-status-text">Загрузка...</span>
            </div>

            <div class="api-controls">
                <button id="btn-refresh" class="btn btn--primary btn--small">↻ Обновить</button>
                <button id="btn-clear" class="btn btn--danger btn--small">🗑 Очистить логи</button>
                <span id="api-count" class="api-count"></span>
            </div>

            <div class="api-filters" id="api-filters">
                <div class="api-filters__group">
                    <div class="api-filters__title">Система</div>
                    <div class="api-filters__list" id="filter-peers"></div>
                </div>
                <div class="api-filters__group">
                    <div class="api-filters__title">Что сделали</div>
                    <div class="api-filters__list" id="filter-ops"></div>
                </div>
                <div class="api-filters__group">
                    <div class="api-filters__title">Колонки</div>
                    <div class="api-filters__list" id="filter-cols"></div>
                </div>
            </div>

            <div class="api-wrap">
                <table class="api-tbl">
                    <thead>
                        <tr>
                            <th data-col="timestamp">Дата/время</th>
                            <th data-col="sender">Отправитель</th>
                            <th data-col="receiver">Получатель</th>
                            <th data-col="peer">Система</th>
                            <th data-col="transport">Способ связи</th>
                            <th data-col="operation">Что сделали</th>
                            <th data-col="status">Результат</th>
                            <th data-col="http">Код ответа</th>
                            <th data-col="file">Файл</th>
                            <th data-col="message">Что произошло</th>
                            <th data-col="tech">Тех. информация</th>
                            <th data-col="response">Ответ сервера</th>
                            <th data-col="done">Обработано</th>
                        </tr>
                    </thead>
                    <tbody id="api-body">
                        <tr><td colspan="13" class="api-empty">Загрузка...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer class="footer">
        <p>XML Parser v5 — Система обработки файлов поставщиков by Denis Kuritsyn · <a href="mailto:denis.kuritsyn@rstls.ru">denis.kuritsyn@rstls.ru</a></p>
    </footer>

    <script>
    (function(){
        var DONE_KEY='api_logs_done';
        var body=document.getElementById('api-body');
        var count=document.getElementById('api-count');
        var stBlock=document.getElementById('api-status');
        var stText=document.getElementById('api-status-text');
        var peersBox=document.getElementById('filter-peers');
        var opsBox=document.getElementById('filter-ops');
        var colsBox=document.getElementById('filter-cols');
        var lastEntries=[];
        var lastFilters={peers:[],operations:[]};
        var prefs={peers:{},operations:{},columns:{}};
        var COLUMN_DEFS=[
            {id:'timestamp',label:'Дата/время'},
            {id:'sender',label:'Отправитель'},
            {id:'receiver',label:'Получатель'},
            {id:'peer',label:'Система'},
            {id:'transport',label:'Способ связи'},
            {id:'operation',label:'Что сделали'},
            {id:'status',label:'Результат'},
            {id:'http',label:'Код ответа'},
            {id:'file',label:'Файл'},
            {id:'message',label:'Что произошло'},
            {id:'tech',label:'Тех. информация'},
            {id:'response',label:'Ответ сервера'},
            {id:'done',label:'Обработано'}
        ];

        function esc(s){
            if(s===null||typeof s==='undefined')return'';
            var d=document.createElement('div');
            d.textContent=String(s);
            return d.innerHTML;
        }
        function badgeCls(s){
            s=(s||'').toUpperCase();
            if(s==='OK')return'api-badge--ok';
            if(s==='ERROR')return'api-badge--error';
            if(s==='SKIP')return'api-badge--skip';
            if(s==='SEND')return'api-badge--send';
            return'';
        }
        function httpCls(c){
            if(!c)return'';
            return c>=200&&c<300?'api-http--ok':'api-http--err';
        }
        function entryKey(e){
            return [e.timestamp||'',e.peer||'',e.operation||'',e.status||'',e.json_file||'',e.file||'',e.message||''].join('|');
        }
        function loadDoneMap(){
            try{
                var raw=localStorage.getItem(DONE_KEY);
                var obj=raw?JSON.parse(raw):{};
                return (obj&&typeof obj==='object')?obj:{};
            }catch(err){
                return {};
            }
        }
        function saveDoneMap(map){
            try{localStorage.setItem(DONE_KEY,JSON.stringify(map));}catch(err){}
        }
        function isChecked(group,id){
            if(!prefs[group]||typeof prefs[group][id]==='undefined')return true;
            return !!prefs[group][id];
        }
        function savePrefs(){
            fetch('api_logs.php?action=save_prefs',{
                method:'POST',
                headers:{'Content-Type':'application/json'},
                body:JSON.stringify({
                    peers:prefs.peers||{},
                    operations:prefs.operations||{},
                    columns:prefs.columns||{}
                })
            }).catch(function(){});
        }
        function asMap(v){
            if(!v||typeof v!=='object'||Object.prototype.toString.call(v)==='[object Array]')return {};
            return v;
        }
        function applyPrefs(raw){
            raw=raw||{};
            prefs.peers=asMap(raw.peers);
            prefs.operations=asMap(raw.operations);
            prefs.columns=asMap(raw.columns);
        }
        function applyColumnVisibility(){
            var nodes=document.querySelectorAll('[data-col]');
            for(var i=0;i<nodes.length;i++){
                var id=nodes[i].getAttribute('data-col');
                if(isChecked('columns',id))nodes[i].classList.remove('api-col--hidden');
                else nodes[i].classList.add('api-col--hidden');
            }
        }
        function visibleColCount(){
            var n=0;
            for(var i=0;i<COLUMN_DEFS.length;i++){
                if(isChecked('columns',COLUMN_DEFS[i].id))n++;
            }
            return n||1;
        }
        function renderColumnFilters(){
            var h='';
            for(var i=0;i<COLUMN_DEFS.length;i++){
                var id=COLUMN_DEFS[i].id;
                var checked=isChecked('columns',id)?' checked':'';
                h+='<label><input type="checkbox" class="api-filter-cb" data-group="columns" data-id="'+esc(id)+'"'+checked+'>'
                    +'<span>'+esc(COLUMN_DEFS[i].label)+'</span></label>';
            }
            colsBox.innerHTML=h;
        }
        function renderFilterList(box,group,items){
            var h='';
            if(!items||!items.length){
                box.innerHTML='<span class="api-count">Пока нет событий</span>';
                return;
            }
            for(var i=0;i<items.length;i++){
                var id=items[i].id;
                var checked=isChecked(group,id)?' checked':'';
                h+='<label><input type="checkbox" class="api-filter-cb" data-group="'+esc(group)+'" data-id="'+esc(id)+'"'+checked+'>'
                    +'<span>'+esc(items[i].label)+'</span></label>';
            }
            box.innerHTML=h;
        }
        function renderFilters(filters){
            lastFilters=filters||{peers:[],operations:[]};
            renderFilterList(peersBox,'peers',lastFilters.peers||[]);
            renderFilterList(opsBox,'operations',lastFilters.operations||[]);
        }
        function entryVisible(e){
            var peer=e.peer||'';
            var op=e.operation||'';
            if(peer && !isChecked('peers',peer))return false;
            if(op && !isChecked('operations',op))return false;
            return true;
        }
        function loadSettings(done){
            fetch('api_logs.php?action=get_settings')
            .then(function(r){return r.json()})
            .then(function(d){
                if(d.enabled){
                    stBlock.className='api-status api-status--on';
                    stText.textContent='Обмен с 1С включён → '+(d.url||'адрес не задан');
                }else{
                    stBlock.className='api-status api-status--off';
                    stText.textContent='Обмен с 1С выключен';
                }
                applyPrefs(d.prefs||{});
                renderColumnFilters();
                applyColumnVisibility();
                if(done)done();
            })
            .catch(function(){
                stText.textContent='Ошибка загрузки настроек';
                if(done)done();
            });
        }
        function renderRows(){
            var cols=visibleColCount();
            if(!lastEntries.length){
                body.innerHTML='<tr><td colspan="'+cols+'" class="api-empty">Записей пока нет. Они появятся, когда парсер обратится к 1С или поставщику.</td></tr>';
                count.textContent='0 записей';
                applyColumnVisibility();
                return;
            }
            var doneMap=loadDoneMap();
            var shown=0;
            var h='';
            for(var i=0;i<lastEntries.length;i++){
                var e=lastEntries[i];
                if(!entryVisible(e))continue;
                shown++;
                var isError=((e.status||'')+'').toUpperCase()==='ERROR'
                    && (e.peer||'')==='1c'
                    && (e.operation||'')==='POST'
                    && !!(e.json_file||e.file);
                var key=entryKey(e);
                var isDone=!!doneMap[key];
                var rowCls=isDone?' api-row--done':'';
                var doneCell='<td class="api-done">—</td>';
                if(isError){
                    doneCell='<td class="api-done"><label>'
                        +'<input type="checkbox" class="api-done-cb" data-key="'+esc(key)+'"'+(isDone?' checked':'')+'>'
                        +'<span>Обработано</span></label></td>';
                }
                var fileName=e.file||e.json_file||'';
                h+='<tr class="'+rowCls.trim()+'" data-key="'+esc(key)+'">'
                    +'<td data-col="timestamp" style="white-space:nowrap">'+esc(e.timestamp)+'</td>'
                    +'<td data-col="sender">'+esc(e.sender_label||'')+'</td>'
                    +'<td data-col="receiver">'+esc(e.receiver_label||'')+'</td>'
                    +'<td data-col="peer">'+esc(e.peer_name||e.peer||'')+'</td>'
                    +'<td data-col="transport">'+esc(e.transport_label||e.transport||'')+'</td>'
                    +'<td data-col="operation">'+esc(e.operation_label||e.operation||'')+'</td>'
                    +'<td data-col="status"><span class="api-badge '+badgeCls(e.status)+'">'+esc(e.status_label||e.status||'')+'</span></td>'
                    +'<td data-col="http" class="api-http '+httpCls(e.http_code)+'">'+(e.http_code?e.http_code:'—')+'</td>'
                    +'<td data-col="file" class="api-file" title="'+esc(fileName)+'">'+esc(fileName||'—')+'</td>'
                    +'<td data-col="message" class="api-msg">'+esc(e.message)+'</td>'
                    +'<td data-col="tech" class="api-tech" title="Нажмите, чтобы раскрыть">'+esc(e.tech||'')+'</td>'
                    +'<td data-col="response" class="api-resp" title="Нажмите, чтобы раскрыть">'+esc(e.response||'')+'</td>'
                    +doneCell.replace('<td class="api-done">','<td class="api-done" data-col="done">')
                    +'</tr>';
            }
            if(!shown){
                body.innerHTML='<tr><td colspan="'+cols+'" class="api-empty">По выбранным галкам записей нет.</td></tr>';
            }else{
                body.innerHTML=h;
            }
            applyColumnVisibility();
            count.textContent='показано '+shown+' из '+lastEntries.length;
        }
        function loadLogs(){
            fetch('api_logs.php?action=get_logs')
            .then(function(r){return r.json()})
            .then(function(d){
                lastEntries=(d&&d.entries)?d.entries:[];
                renderFilters(d&&d.filters?d.filters:{peers:[],operations:[]});
                renderRows();
            })
            .catch(function(err){
                body.innerHTML='<tr><td colspan="'+visibleColCount()+'" class="api-empty">Ошибка: '+esc(err.message)+'</td></tr>';
            });
        }
        document.getElementById('api-filters').addEventListener('change',function(ev){
            var t=ev.target;
            if(!t||!t.classList||!t.classList.contains('api-filter-cb'))return;
            var group=t.getAttribute('data-group')||'';
            var id=t.getAttribute('data-id')||'';
            if(!group||!id)return;
            prefs[group]=asMap(prefs[group]);
            prefs[group][id]=!!t.checked;
            savePrefs();
            if(group==='columns'){
                applyColumnVisibility();
            }else{
                renderRows();
            }
        });
        body.addEventListener('click',function(ev){
            var t=ev.target;
            if(!t||!t.classList)return;
            if(t.classList.contains('api-tech')||t.classList.contains('api-resp')){
                if(t.classList.contains('api-cell--open'))t.classList.remove('api-cell--open');
                else t.classList.add('api-cell--open');
            }
        });
        body.addEventListener('change',function(ev){
            var t=ev.target;
            if(!t||!t.classList||!t.classList.contains('api-done-cb'))return;
            var key=t.getAttribute('data-key')||'';
            if(!key)return;
            var map=loadDoneMap();
            if(t.checked){map[key]=1;}else{delete map[key];}
            saveDoneMap(map);
            var row=t.parentNode;
            while(row&&row.tagName!=='TR'){row=row.parentNode;}
            if(row){
                if(t.checked){row.classList.add('api-row--done');}
                else{row.classList.remove('api-row--done');}
            }
        });
        document.getElementById('btn-refresh').addEventListener('click',function(){loadLogs();loadSettings()});
        document.getElementById('btn-clear').addEventListener('click',function(){
            if(!confirm('Очистить журнал внешних обращений?'))return;
            fetch('api_logs.php?action=clear_logs').then(function(r){return r.json()}).then(function(){loadLogs()});
        });
        loadSettings(function(){ loadLogs(); });
        setInterval(loadLogs,10000);
    })();
    </script>
</body>
</html>
