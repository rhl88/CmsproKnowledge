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
        .batch-index-panel { padding: 16px 18px; }
        .batch-index-tip { margin-bottom: 10px; font-size: 13px; color: #5f5f5f; line-height: 20px; }
        .batch-index-radios { display: flex; flex-wrap: wrap; gap: 8px 16px; margin-bottom: 10px; }
        .batch-index-radios .layui-form-radio { margin: 0; padding-right: 0; }
        .batch-index-note { padding: 8px 10px; border-radius: 4px; background: #f5f5f5; color: #5f5f5f; font-size: 12px; line-height: 19px; }
        .batch-index-progress { margin-top: 14px; }
        .batch-index-progress-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; font-size: 12px; color: #5f5f5f; }
        .batch-index-progress .layui-progress { height: 8px; background: #f5f5f5; }
        .batch-index-progress .layui-progress-bar { height: 8px; background: #1e9fff; }
        .batch-index-summary { margin-top: 8px; font-size: 12px; color: #000; line-height: 20px; word-break: break-all; }
        .batch-index-errors { margin-top: 8px; padding: 8px 10px; max-height: 90px; overflow: auto; border-radius: 4px; background: #f5f5f5; color: #ff5722; font-size: 12px; line-height: 19px; }
        .batch-index-actions { margin-top: 14px; text-align: right; }
        .batch-index-actions .layui-btn + .layui-btn { margin-left: 8px; }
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
            @if($canCreate || $canReindex)
            <div class="layui-btn-container" style="margin-bottom: 10px;">
                @if($canCreate)
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn" data-permission="cmspro.knowledge.document.create">
                    <i class="layui-icon layui-icon-add-1"></i> 新增文档
                </button>
                <button type="button" class="layui-btn layui-btn-sm" id="uploadBtn" data-permission="cmspro.knowledge.document.create">
                    <i class="layui-icon layui-icon-upload"></i> 上传文档
                </button>
                @endif
                @if($canReindex)
                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="batchReindexBtn" data-permission="cmspro.knowledge.document.reindex">
                    <i class="layui-icon layui-icon-refresh"></i> 批量索引
                </button>
                @endif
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
    var batchIndexRunning = false;
    var batchIndexLayerIndex = 0;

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

    function openBatchReindex() {
        var kbId = String($('select[name="kb_id"]').val() || '');
        var scopeText = kbId
            ? '当前列表已选择知识库，仅处理该知识库下的文档。'
            : '将处理全部知识库中符合状态条件的文档。';
        var html = '<div class="batch-index-panel">'
            + '<div class="layui-form" lay-filter="batchIndexForm">'
            + '<div class="batch-index-tip">选择要执行索引的文档状态：</div>'
            + '<div class="batch-index-radios">'
            + '<input type="radio" name="batch_status" value="pending" title="待索引" checked>'
            + '<input type="radio" name="batch_status" value="failed" title="索引失败">'
            + '<input type="radio" name="batch_status" value="keyword" title="关键词模式">'
            + '<input type="radio" name="batch_status" value="ready" title="已索引（强制重建）">'
            + '<input type="radio" name="batch_status" value="all" title="全部可索引">'
            + '</div>'
            + '</div>'
            + '<div class="batch-index-note">' + scopeText + ' 源缺失文档不参与批量索引，请先恢复源文件并重新同步。</div>'
            + '<div class="batch-index-progress" id="batchIndexProgress" style="display:none;">'
            + '<div class="batch-index-progress-head"><span id="batchIndexProgressLabel">正在准备...</span><span id="batchIndexProgressPercent">0%</span></div>'
            + '<div class="layui-progress" lay-showpercent="false"><div class="layui-progress-bar" id="batchIndexProgressBar" lay-percent="0%" style="width:0%;"></div></div>'
            + '<div class="batch-index-summary" id="batchIndexSummary"></div>'
            + '<div class="batch-index-errors" id="batchIndexErrors" style="display:none;"></div>'
            + '</div>'
            + '<div class="batch-index-actions">'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="batchIndexStartBtn">开始索引</button>'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="batchIndexCloseBtn">关闭</button>'
            + '</div>'
            + '</div>';

        batchIndexLayerIndex = layer.open({
            type: 1,
            title: '批量索引',
            area: ['500px', '430px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            success: function () {
                form.render('radio', 'batchIndexForm');
            },
            cancel: function () {
                if (batchIndexRunning) {
                    layer.msg('正在批量索引，请等待完成后再关闭', { icon: 0, time: 1500 });
                    return false;
                }
            },
            end: function () {
                batchIndexRunning = false;
                batchIndexLayerIndex = 0;
            }
        });
    }

    function startBatchReindex(status, kbId) {
        if (batchIndexRunning) { return; }
        batchIndexRunning = true;

        var summary = { processed: 0, indexed: 0, keyword: 0, failed: 0 };
        var total = 0;
        var cursor = 0;
        var errors = [];
        var $startBtn = $('#batchIndexStartBtn');

        $startBtn.addClass('layui-btn-disabled');
        $('#batchIndexProgress').show();
        $('#batchIndexErrors').hide().empty();
        $('#batchIndexSummary').text('准备处理符合条件的文档...');

        function renderProgress(done) {
            var percent = done ? 100 : (total > 0 ? Math.min(100, Math.floor(summary.processed / total * 100)) : 0);
            $('#batchIndexProgressBar').css('width', percent + '%').attr('lay-percent', percent + '%');
            $('#batchIndexProgressPercent').text(percent + '%');

            if (done) {
                $('#batchIndexProgressLabel').text(summary.processed === 0 ? '没有符合条件的文档' : '批量索引完成');
            } else if (total > 0) {
                $('#batchIndexProgressLabel').text('正在索引 ' + summary.processed + ' / ' + total + ' 篇');
            } else {
                $('#batchIndexProgressLabel').text('正在索引，已处理 ' + summary.processed + ' 篇');
            }

            $('#batchIndexSummary').text(
                '已处理 ' + summary.processed + ' 篇：已索引 ' + summary.indexed
                + '，关键词模式 ' + summary.keyword + '，失败 ' + summary.failed
            );

            if (errors.length) {
                var lines = [];
                for (var i = 0; i < errors.length; i++) {
                    lines.push(escapeHtml(errors[i]));
                }
                $('#batchIndexErrors').html(lines.join('<br>')).show();
            } else {
                $('#batchIndexErrors').hide().empty();
            }
        }

        function finishError(message) {
            batchIndexRunning = false;
            $startBtn.removeClass('layui-btn-disabled');
            $('#batchIndexProgressLabel').text(message || '批量索引中断');
        }

        function next() {
            $.ajax({
                url: '/api/admin/cmspro/knowledge/documents/batch-reindex',
                type: 'POST',
                dataType: 'json',
                contentType: 'application/json',
                data: JSON.stringify({
                    status: status,
                    after_id: cursor,
                    kb_id: kbId,
                    batch_size: 10
                }),
                success: function (res) {
                    if (!res || res.code !== 0) {
                        finishError('批量索引失败');
                        layer.msg((res && res.message) || '批量索引失败', { icon: 2, time: 3000 });
                        return;
                    }

                    var d = res.data || {};
                    if (cursor === 0) {
                        total = parseInt(d.total || 0, 10);
                    }
                    summary.processed += parseInt(d.batch_processed || 0, 10);
                    summary.indexed += parseInt(d.indexed || 0, 10);
                    summary.keyword += parseInt(d.keyword || 0, 10);
                    summary.failed += parseInt(d.failed || 0, 10);
                    if (Array.isArray(d.errors)) {
                        for (var i = 0; i < d.errors.length; i++) {
                            if (errors.length >= 5) { break; }
                            var item = d.errors[i] || {};
                            var prefix = item.title ? (item.title + '：') : (item.id ? ('#' + item.id + '：') : '');
                            errors.push(prefix + (item.message || '索引失败'));
                        }
                    }
                    cursor = parseInt(d.next_id || cursor, 10);

                    if (d.done) {
                        renderProgress(true);
                        batchIndexRunning = false;
                        $startBtn.removeClass('layui-btn-disabled');
                        var doneMsg = summary.processed === 0
                            ? '没有符合条件的文档'
                            : ('批量索引完成：已处理 ' + summary.processed + ' 篇，已索引 ' + summary.indexed
                                + '，关键词模式 ' + summary.keyword + '，失败 ' + summary.failed);
                        layer.msg(doneMsg, { icon: summary.failed > 0 ? 2 : 1, time: 3000 });
                        table.reload('table');
                        return;
                    }

                    renderProgress(false);
                    next();
                },
                error: function (xhr) {
                    apiError(xhr);
                    finishError('批量索引中断，可重新点击开始继续');
                }
            });
        }

        renderProgress(false);
        next();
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

    $('#batchReindexBtn').on('click', function () {
        if (batchIndexRunning) {
            layer.msg('正在批量索引，请稍后再试', { icon: 0, time: 1500 });
            return;
        }
        openBatchReindex();
    });

    $(document).on('click', '#batchIndexStartBtn', function () {
        if (batchIndexRunning || $(this).hasClass('layui-btn-disabled')) { return; }
        var status = $('input[name="batch_status"]:checked').val() || '';
        if (!status) {
            layer.msg('请选择要索引的文档状态', { icon: 0 });
            return;
        }
        var kbId = parseInt($('select[name="kb_id"]').val(), 10) || 0;
        startBatchReindex(status, kbId);
    });

    $(document).on('click', '#batchIndexCloseBtn', function () {
        if (batchIndexRunning) {
            layer.msg('正在批量索引，请等待完成后再关闭', { icon: 0, time: 1500 });
            return;
        }
        if (batchIndexLayerIndex) {
            layer.close(batchIndexLayerIndex);
        }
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