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
            'url'     => isset($apiConfig['url']) ? $apiConfig['url'] : ''
        ), JSON_UNESCAPED_UNICODE);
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
                <nav class="nav">
                    <a href="index.php" class="nav__link">Панель управления</a>
                    <a href="data.php" class="nav__link">Обработанные заказы</a>
                    <a href="api_logs.php" class="nav__link nav__link--active">Логи API</a>
                    <a href="test.php" class="nav__link">Тесты</a>
                </nav>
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
                    <div class="api-filters__title">Кто</div>
                    <div class="api-filters__list" id="filter-peers"></div>
                </div>
                <div class="api-filters__group">
                    <div class="api-filters__title">Что сделали</div>
                    <div class="api-filters__list" id="filter-ops"></div>
                </div>
            </div>

            <div class="api-wrap">
                <table class="api-tbl">
                    <thead>
                        <tr>
                            <th>Дата/время</th>
                            <th>Куда</th>
                            <th>Кто</th>
                            <th>Способ связи</th>
                            <th>Что сделали</th>
                            <th>Результат</th>
                            <th>Код ответа</th>
                            <th>Файл</th>
                            <th>Что произошло</th>
                            <th>Тех. информация</th>
                            <th>Ответ сервера</th>
                            <th>Обработано</th>
                        </tr>
                    </thead>
                    <tbody id="api-body">
                        <tr><td colspan="12" class="api-empty">Загрузка...</td></tr>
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
        var FILTER_KEY='api_logs_filters';
        var body=document.getElementById('api-body');
        var count=document.getElementById('api-count');
        var stBlock=document.getElementById('api-status');
        var stText=document.getElementById('api-status-text');
        var peersBox=document.getElementById('filter-peers');
        var opsBox=document.getElementById('filter-ops');
        var lastEntries=[];
        var lastFilters={peers:[],operations:[]};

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
        function loadFilterState(){
            try{
                var raw=localStorage.getItem(FILTER_KEY);
                var obj=raw?JSON.parse(raw):{};
                return (obj&&typeof obj==='object')?obj:{};
            }catch(err){
                return {};
            }
        }
        function saveFilterState(state){
            try{localStorage.setItem(FILTER_KEY,JSON.stringify(state));}catch(err){}
        }
        function isChecked(group,id){
            var state=loadFilterState();
            if(!state[group]||typeof state[group][id]==='undefined')return true;
            return !!state[group][id];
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
        function loadSettings(){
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
            })
            .catch(function(){stText.textContent='Ошибка загрузки настроек'});
        }
        function renderRows(){
            if(!lastEntries.length){
                body.innerHTML='<tr><td colspan="12" class="api-empty">Записей пока нет. Они появятся, когда парсер обратится к 1С или поставщику.</td></tr>';
                count.textContent='0 записей';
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
                    +'<td style="white-space:nowrap">'+esc(e.timestamp)+'</td>'
                    +'<td>'+esc(e.direction_label||'')+'</td>'
                    +'<td>'+esc(e.peer_name||e.peer||'')+'</td>'
                    +'<td>'+esc(e.transport_label||e.transport||'')+'</td>'
                    +'<td>'+esc(e.operation_label||e.operation||'')+'</td>'
                    +'<td><span class="api-badge '+badgeCls(e.status)+'">'+esc(e.status_label||e.status||'')+'</span></td>'
                    +'<td class="api-http '+httpCls(e.http_code)+'">'+(e.http_code?e.http_code:'—')+'</td>'
                    +'<td class="api-file" title="'+esc(fileName)+'">'+esc(fileName||'—')+'</td>'
                    +'<td class="api-msg">'+esc(e.message)+'</td>'
                    +'<td class="api-tech" title="Нажмите, чтобы раскрыть">'+esc(e.tech||'')+'</td>'
                    +'<td class="api-resp" title="Нажмите, чтобы раскрыть">'+esc(e.response||'')+'</td>'
                    +doneCell
                    +'</tr>';
            }
            if(!shown){
                body.innerHTML='<tr><td colspan="12" class="api-empty">По выбранным галкам записей нет.</td></tr>';
            }else{
                body.innerHTML=h;
            }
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
                body.innerHTML='<tr><td colspan="12" class="api-empty">Ошибка: '+esc(err.message)+'</td></tr>';
            });
        }
        document.getElementById('api-filters').addEventListener('change',function(ev){
            var t=ev.target;
            if(!t||!t.classList||!t.classList.contains('api-filter-cb'))return;
            var group=t.getAttribute('data-group')||'';
            var id=t.getAttribute('data-id')||'';
            if(!group||!id)return;
            var state=loadFilterState();
            if(!state[group])state[group]={};
            state[group][id]=!!t.checked;
            saveFilterState(state);
            renderRows();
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
        loadSettings();
        loadLogs();
        setInterval(loadLogs,10000);
    })();
    </script>
</body>
</html>
