// Row management for the "Call Webhook" workflow action.
// Mirrors the Send Email / WhatsApp actions (add/load/clear line helpers).

var mtsWhHeaderLn = {};
var mtsWhFieldLn = {};

// Remove button for a table row, or (with a class name) for the closest block with that class.
function mtsWhRemoveButton(blockClass) {
    var onclick = blockClass ? "var b=this.closest(\"." + blockClass + "\");b.parentNode.removeChild(b);" : "clear_mtsWhLine(this);";
    return "<button type='button' class='button mts-wh-remove' tabindex='116' onclick='" + onclick + "' title='Remove'><span class='suitepicon suitepicon-action-minus'></span></button>";
}

function add_mtsWhHeaderLine(ln) {
    if (mtsWhHeaderLn[ln] == null) {
        mtsWhHeaderLn[ln] = 0;
    }
    var cln = mtsWhHeaderLn[ln];
    var x = document.getElementById('mtsWhHeaderLine' + ln + '_body').insertRow(-1);

    x.insertCell(0).innerHTML = "<input type='text' tabindex='116' name='aow_actions_param[" + ln + "][header_name][" + cln + "]' id='aow_actions_param" + ln + "_header_name" + cln + "' placeholder='Authorization'>";
    x.insertCell(1).innerHTML = "<input type='text' tabindex='116' name='aow_actions_param[" + ln + "][header_value][" + cln + "]' id='aow_actions_param" + ln + "_header_value" + cln + "' placeholder='Bearer ...'>";
    var c = x.insertCell(2);
    c.className = 'mts-wh-action';
    c.innerHTML = mtsWhRemoveButton();

    mtsWhHeaderLn[ln]++;
    return cln;
}

function load_mtsWhHeaderLine(ln, name, value) {
    var cln = add_mtsWhHeaderLine(ln);
    document.getElementById('aow_actions_param' + ln + '_header_name' + cln).value = name;
    document.getElementById('aow_actions_param' + ln + '_header_value' + cln).value = value;
}

function add_mtsWhFieldLine(ln) {
    if (mtsWhFieldLn[ln] == null) {
        mtsWhFieldLn[ln] = 0;
    }
    var cln = mtsWhFieldLn[ln];
    var fieldList = document.getElementById('mts_wh_field_list' + ln).value;
    var x = document.getElementById('mtsWhFieldLine' + ln + '_body').insertRow(-1);

    x.insertCell(0).innerHTML = "<select tabindex='116' name='aow_actions_param[" + ln + "][field_name][" + cln + "]' id='aow_actions_param" + ln + "_field_name" + cln + "' onchange='mtsWhDefaultKey(" + ln + "," + cln + ");'>" + fieldList + "</select>";
    x.insertCell(1).innerHTML = "<input type='text' tabindex='116' name='aow_actions_param[" + ln + "][field_key][" + cln + "]' id='aow_actions_param" + ln + "_field_key" + cln + "'>";
    var c = x.insertCell(2);
    c.className = 'mts-wh-action';
    c.innerHTML = mtsWhRemoveButton();

    mtsWhFieldLn[ln]++;
    return cln;
}

function load_mtsWhFieldLine(ln, field, key) {
    var cln = add_mtsWhFieldLine(ln);
    document.getElementById('aow_actions_param' + ln + '_field_name' + cln).value = field;
    document.getElementById('aow_actions_param' + ln + '_field_key' + cln).value = key;
}

// Pre-fill the JSON key with the field name when it is still empty.
function mtsWhDefaultKey(ln, cln) {
    var key = document.getElementById('aow_actions_param' + ln + '_field_key' + cln);
    if (key.value === '') {
        key.value = document.getElementById('aow_actions_param' + ln + '_field_name' + cln).value;
    }
}

function clear_mtsWhLine(btn) {
    var row = btn.parentNode.parentNode;
    row.parentNode.removeChild(row);
}

// Field rows are only used when "Send all fields" is not ticked.
function show_mtsWhFields(ln) {
    var all = document.getElementById('aow_actions_param' + ln + '_send_all_fields').checked;
    document.getElementById('mtsWhFields' + ln).style.display = all ? 'none' : '';
}

function show_mtsWhSignature(ln) {
    var type = document.getElementById('aow_actions_param' + ln + '_signature_type').value;
    document.getElementById('mtsWhSecret' + ln).style.display = (type === 'none') ? 'none' : '';
    document.getElementById('mtsWhSigHeader' + ln).style.display = (type === 'hmac') ? '' : 'none';
}

// ── Related records: one block per relationship (link) with its own field rows ──

var mtsWhRelLn = {};
var mtsWhRelFieldLn = {};
var mtsWhRelOptions = {};

function add_mtsWhRelLine(ln) {
    if (mtsWhRelLn[ln] == null) {
        mtsWhRelLn[ln] = 0;
    }
    var rln = mtsWhRelLn[ln];
    var id = ln + '_' + rln;
    var box = document.getElementById('mtsWhRelLines' + ln);
    var root = box.closest('.mts-webhook');
    var linkList = document.getElementById('mts_wh_link_list' + ln).value;

    var block = document.createElement('div');
    block.className = 'mts-wh-rel';
    block.id = 'mtsWhRel' + id;
    block.innerHTML =
        "<div class='mts-wh-inline'>"
        + "<select class='mts-wh-grow' tabindex='116' name='aow_actions_param[" + ln + "][link_name][" + rln + "]' id='aow_actions_param" + ln + "_link_name" + rln + "' onchange='show_mtsWhRelFields(" + ln + "," + rln + ");'>" + linkList + "</select>"
        + "<input type='text' class='mts-wh-rel-key' tabindex='116' name='aow_actions_param[" + ln + "][link_key][" + rln + "]' id='aow_actions_param" + ln + "_link_key" + rln + "' placeholder='" + root.getAttribute('data-lbl-key') + "'>"
        + mtsWhRemoveButton('mts-wh-rel')
        + "</div>"
        + "<table class='mts-wh-rows'><thead><tr><th>" + root.getAttribute('data-lbl-field') + "</th><th>" + root.getAttribute('data-lbl-key') + "</th><th></th></tr></thead>"
        + "<tbody id='mtsWhRelField" + id + "_body'></tbody></table>"
        + "<button type='button' class='button' onclick='add_mtsWhRelFieldLine(" + ln + "," + rln + ")'>+ " + root.getAttribute('data-lbl-add-field') + "</button>";
    box.appendChild(block);

    mtsWhRelOptions[id] = '';
    mtsWhRelLn[ln]++;
    return rln;
}

function add_mtsWhRelFieldLine(ln, rln) {
    var id = ln + '_' + rln;
    if (mtsWhRelFieldLn[id] == null) {
        mtsWhRelFieldLn[id] = 0;
    }
    var f = mtsWhRelFieldLn[id];
    var x = document.getElementById('mtsWhRelField' + id + '_body').insertRow(-1);

    x.insertCell(0).innerHTML = "<select tabindex='116' name='aow_actions_param[" + ln + "][link_field_name][" + rln + "][" + f + "]' id='aow_actions_param" + ln + "_link_field_name" + rln + "_" + f + "' onchange='mtsWhRelDefaultKey(" + ln + "," + rln + "," + f + ");'>" + mtsWhRelOptions[id] + "</select>";
    x.insertCell(1).innerHTML = "<input type='text' tabindex='116' name='aow_actions_param[" + ln + "][link_field_key][" + rln + "][" + f + "]' id='aow_actions_param" + ln + "_link_field_key" + rln + "_" + f + "'>";
    var c = x.insertCell(2);
    c.className = 'mts-wh-action';
    c.innerHTML = mtsWhRemoveButton();

    mtsWhRelFieldLn[id]++;
    return f;
}

// Load the related module's fields (core AOW_WorkFlow getModuleFields) for this block.
function show_mtsWhRelFields(ln, rln, done) {
    var id = ln + '_' + rln;
    var link = document.getElementById('aow_actions_param' + ln + '_link_name' + rln).value;
    var key = document.getElementById('aow_actions_param' + ln + '_link_key' + rln);
    if (!done) {
        document.getElementById('mtsWhRelField' + id + '_body').innerHTML = '';
        key.value = link;
    }
    mtsWhRelOptions[id] = '';
    if (link === '') {
        return;
    }
    var module = document.getElementById('mts_wh_module' + ln).value;
    $.get('index.php', {
        module: 'AOW_WorkFlow',
        action: 'getModuleFields',
        view: 'EditView',
        aow_module: module,
        rel_field: link,
        'override[]': 'email1'
    }, function (options) {
        mtsWhRelOptions[id] = options;
        if (done) {
            done();
        }
    });
}

function load_mtsWhRelLine(ln, link, key, fields, keys) {
    var rln = add_mtsWhRelLine(ln);
    document.getElementById('aow_actions_param' + ln + '_link_name' + rln).value = link;
    document.getElementById('aow_actions_param' + ln + '_link_key' + rln).value = key;
    show_mtsWhRelFields(ln, rln, function () {
        for (var i = 0; i < fields.length; i++) {
            var f = add_mtsWhRelFieldLine(ln, rln);
            document.getElementById('aow_actions_param' + ln + '_link_field_name' + rln + '_' + f).value = fields[i];
            document.getElementById('aow_actions_param' + ln + '_link_field_key' + rln + '_' + f).value = keys[i] || '';
        }
    });
}

function mtsWhRelDefaultKey(ln, rln, f) {
    var key = document.getElementById('aow_actions_param' + ln + '_link_field_key' + rln + '_' + f);
    if (key.value === '') {
        key.value = document.getElementById('aow_actions_param' + ln + '_link_field_name' + rln + '_' + f).value;
    }
}

// Authentication rows carry data-auth="<types>" ("*" = always shown).
function show_mtsWhAuth(ln) {
    var type = document.getElementById('aow_actions_param' + ln + '_auth_type').value;
    var rows = document.getElementById('mtsWhAuth' + ln).querySelectorAll('tr[data-auth]');
    for (var i = 0; i < rows.length; i++) {
        var types = rows[i].getAttribute('data-auth').split(' ');
        rows[i].style.display = (types.indexOf('*') !== -1 || types.indexOf(type) !== -1) ? '' : 'none';
    }
}
