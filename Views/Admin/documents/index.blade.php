<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>文档管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
        .doc-list-tip { margin-bottom: 10px; font-size: 12px; color: #5f5f5f; }
        .doc-preview { padding: 16px 20px; }
        .doc-preview-meta { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 18px; margin-bottom: 12px; }
        .doc-preview-meta div { font-size: 13px; color: #5f5f5f; }
        .doc-preview-meta strong { margin-left: 4px; color: #000; font-weight: 500; }
        .doc-preview-error { margin-bottom: 12px; padding: 8px 12px; border: 1px solid #ff5722; border-radius: 4px; color: #ff5722; font-size: 13px; }
        .doc-preview-content { max-height: 330px; padding: 12px; overflow: auto; border: 1px solid #e6e6e6; border-radius: 4px; background: #f5f5f5; color: #000; font-size: 13px; line-height: 1.7; white-space: pre-wrap; word-break: break-word; }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php
    $admin = auth('admin')->user();
    $canCreate = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.document.create'));
    $canEdit = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.document.edit'));
    $canDelete = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.document.delete'));
    $canReindex = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.document.reindex'));
@endphp
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" action="" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width: 190px;">
                        <select name="kb_id">
                            <option value="">全部知识库</option>
                            @foreach($bases as $base)
                                <option value="{{ $base['id'] }}" @if((int) $filterKbId === (int) $base['id']) selected @endif>{{ $base['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <input type="text" name="keyword" placeholder="文档标题" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width: 130px;">
                        <select name="status">
                            <option value="">全部状态</option>
                            <option value="ready">已索引</option>
                            <option value="keyword">关键词模式</option>
                            <option value="pending">待索引</option>
                            <option value="failed">索引失败</option>
                            <option value="source_missing">源缺失</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-sm" lay-submit lay-filter="query">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                    <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary" id="resetBtn">
                        <i class="layui-icon layui-icon-refresh"></i> 重置
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            @if($canCreate)
            <div class="layui-btn-container" style="margin-bottom: 10px;">
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn" data-permission="cmspro.knowledge.document.create">
                    <i class="layui-icon layui-icon-add-1"></i> 新增文档
                </button>
                <button type="button" class="layui-btn layui-btn-sm" id="uploadBtn" data-permission="cmspro.knowledge.document.create">
                    <i class="layui-icon layui-icon-upload"></i> 上传文档
                </button>
            </div>
            @endif
            <div class="doc-list-tip"><i class="layui-icon layui-icon-tips"></i> 双击文档行可预览详细信息；Markdown 文档同步的文档为只读，修改请回原文档应用</div>
            <table id="table" lay-filter="table"></table>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    var redirect = encodeURIComponent(window.location.pathname + window.location.search);
                    window.location.href = '/admin/login?redirect=' + redirect;
                });
            }
        }
    });

    var CAN_EDIT = {{ $canEdit ? 'true' : 'false' }};
    var CAN_DELETE = {{ $canDelete ? 'true' : 'false' }};
    var CAN_REINDEX = {{ $canReindex ? 'true' : 'false' }};
    var searchForm = $('form[lay-filter="searchForm"]');
    var currentKbId = String({{ (int) $filterKbId }});

    form.render('select');

    function getWhere() {
        var where = {};
        $.each(searchForm.serializeArray(), function (_, field) {
            if (field.value !== '') { where[field.name] = field.value; }
        });
        return where;
    }

    function apiError(xhr) {
        if (xhr.status === 401) { return; }
        var res = xhr.responseJSON || {};
        var msg = res.message || '请求失败';
        if (res.data && typeof res.data === 'object' && !Array.isArray(res.data)) {
            var keys = Object.keys(res.data);
            if (keys.length) {
                var v = res.data[keys[0]];
                msg = Array.isArray(v) ? v[0] : v;
            }
        }
        layer.msg(msg, { icon: 2, time: 2500 });
    }

    function escapeHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function openForm(url, title, area) {
        layer.open({
            type: 2,
            title: title,
            area: area || ['660px', '620px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            end: function () { reloadList(); },
            content: url
        });
    }

    function openPreview(row) {
        var loading = layer.load(2);
        $.ajax({
            url: '/api/admin/cmspro/knowledge/documents/' + row.id,
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                layer.close(loading);
                if (res.code !== 0) {
                    layer.msg(res.message || '加载失败', { icon: 2, time: 2500 });
                    return;
                }
                var d = res.data || {};
                var html = '<div class="doc-preview">';
                html += '<div class="doc-preview-meta">';
                html += '<div>知识库<strong>' + escapeHtml(row.kb_name || '-') + '</strong></div>';
                html += '<div>来源<strong>' + escapeHtml(d.source_label || '-') + '</strong></div>';
                html += '<div>状态<strong>' + escapeHtml(d.status_label || d.status || '-') + '</strong></div>';
                html += '<div>片段数<strong>' + escapeHtml(d.chunk_count) + '</strong></div>';
                html += '<div>字符数<strong>' + escapeHtml(d.char_count) + '</strong></div>';
                html += '<div>文件名<strong>' + escapeHtml(d.file_name || '-') + '</strong></div>';
                html += '<div>最后索引<strong>' + escapeHtml(d.last_index_at || '-') + '</strong></div>';
                html += '<div>创建时间<strong>' + escapeHtml(d.create_time || '-') + '</strong></div>';
                html += '<div>更新时间<strong>' + escapeHtml(d.update_time || '-') + '</strong></div>';
                html += '</div>';
                if (d.error_message) {
                    html += '<div class="doc-preview-error"><i class="layui-icon layui-icon-close-fill"></i> ' + escapeHtml(d.error_message) + '</div>';
                }
                html += '<div class="doc-preview-content">' + escapeHtml(d.content || '（无正文）') + '</div>';
                html += '</div>';
                layer.open({
                    type: 1,
                    title: '文档预览 - ' + escapeHtml(d.title || row.title || ''),
                    area: ['660px', '620px'],
                    shade: [0.5, '#000'],
                    shadeClose: 0,
                    closeBtn: 1,
                    end: function () {},
                    content: html
                });
            },
            error: function (xhr) {
                layer.close(loading);
                apiError(xhr);
            }
        });
    }

    window.reloadList = function () { table.reload('table'); };

    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/knowledge/documents',
        method: 'get',
        request: { pageName: 'page', limitName: 'per_page' },
        where: getWhere(),
        skin: false,
        page: { layout: ['count', 'prev', 'page', 'next', 'limit', 'skip'], groups: 3, limit: 15, limits: [10, 15, 20, 50, 100] },
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : (res.code || 1),
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data && res.data.items ? res.data.items : []
            };
        },
        cols: [[
            { field: 'id', title: 'ID', width: 70 },
            { field: 'title', title: '标题', minWidth: 190, templet: function (d) { return escapeHtml(d.title); } },
            { field: 'kb_name', title: '知识库', width: 150, templet: function (d) { return escapeHtml(d.kb_name || '-'); } },
            { field: 'source_label', title: '来源', width: 95, templet: function (d) { return escapeHtml(d.source_label || '-'); } },
            { field: 'status', title: '状态', width: 100, align: 'center', templet: function (d) {
                var map = {
                    ready: '<span class="layui-badge layui-bg-green">已索引</span>',
                    keyword: '<span class="layui-badge layui-bg-orange">关键词模式</span>',
                    pending: '<span class="layui-badge layui-bg-orange">待索引</span>',
                    failed: '<span class="layui-badge">索引失败</span>',
                    source_missing: '<span class="layui-badge layui-bg-gray">源缺失</span>'
                };
                var html = map[d.status] || '<span class="layui-badge layui-bg-gray">未知</span>';
                if (d.status !== 'ready' && d.error_message) {
                    html = '<span title="' + escapeHtml(d.error_message) + '">' + html + '</span>';
                }
                return html;
            } },
            { field: 'chunk_count', title: '片段数', width: 85, align: 'center' },
            { field: 'char_count', title: '字符数', width: 90, align: 'center' },
            { field: 'update_time', title: '更新时间', width: 170 },
            { title: '操作', width: 230, fixed: 'right', align: 'center', templet: function (d) {
                var html = '';
                if (d.read_only) {
                    if (CAN_REINDEX) { html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" data-permission="cmspro.knowledge.document.reindex" lay-event="reindex">重建索引</button>'; }
                    html += '<span class="layui-badge layui-bg-gray" title="Markdown 文档同步的文档为只读，请在原文档应用中修改">只读</span>';
                    return html;
                }
                if (CAN_REINDEX) { html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" data-permission="cmspro.knowledge.document.reindex" lay-event="reindex">重建索引</button>'; }
                if (CAN_EDIT) { html += '<button type="button" class="layui-btn layui-btn-xs" data-permission="cmspro.knowledge.document.edit" lay-event="edit">编辑</button>'; }
                if (CAN_DELETE) { html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-danger" data-permission="cmspro.knowledge.document.delete" lay-event="del">删除</button>'; }
                return html;
            } }
        ]],
        done: function () {
            if (window.hidePermButtons) { window.hidePermButtons(document); }
            if (window.applyEmptyState) { window.applyEmptyState(); }
        }
    });

    form.on('submit(query)', function () {
        table.reload('table', { where: getWhere(), page: { curr: 1 } });
        return false;
    });

    $('#resetBtn').on('click', function () {
        setTimeout(function () {
            form.render('select');
            table.reload('table', { where: getWhere(), page: { curr: 1 } });
        }, 0);
    });

    $('#addBtn').on('click', function () {
        var url = '/admin/cmspro/knowledge/documents/create';
        var kbId = $('select[name="kb_id"]').val();
        if (kbId) { url += '?kb_id=' + encodeURIComponent(kbId); }
        openForm(url, '新增文档', ['660px', '620px']);
    });

    $('#uploadBtn').on('click', function () {
        var url = '/admin/cmspro/knowledge/documents/upload';
        var kbId = $('select[name="kb_id"]').val();
        if (kbId) { url += '?kb_id=' + encodeURIComponent(kbId); }
        openForm(url, '上传文档', ['575px', '420px']);
    });

    table.on('rowDouble(table)', function (obj) {
        openPreview(obj.data || {});
    });

    table.on('tool(table)', function (obj) {
        var d = obj.data || {};

        if (obj.event === 'edit') {
            openForm('/admin/cmspro/knowledge/documents/' + d.id + '/edit', '编辑文档', ['660px', '620px']);
            return;
        }

        if (obj.event === 'reindex') {
            var loading = layer.load(2);
            $.ajax({
                url: '/api/admin/cmspro/knowledge/documents/' + d.id + '/reindex',
                type: 'POST',
                dataType: 'json',
                complete: function () { layer.close(loading); },
                success: function (res) {
                    if (res.code === 0) {
                        var ok = res.data && res.data.status === 'ready';
                        layer.msg(res.message || (ok ? '索引完成' : '索引失败'), { icon: ok ? 1 : 2, time: ok ? 1500 : 3500 });
                        table.reload('table');
                    } else {
                        layer.msg(res.message || '操作失败', { icon: 2, time: 3000 });
                    }
                },
                error: apiError
            });
            return;
        }

        if (obj.event === 'del') {
            layer.confirm('确定删除文档「' + escapeHtml(d.title) + '」？对应向量片段也会一并清理。', { icon: 3, title: '删除确认' }, function (index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/knowledge/documents/' + d.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg('已删除', { icon: 1, time: 1200 });
                            table.reload('table');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    },
                    error: apiError
                });
            });
        }
    });
});
</script>
</body>
</html>