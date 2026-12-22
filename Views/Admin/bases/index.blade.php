<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>知识库</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .kb-notice { margin-bottom: 15px; }
        .kb-notice .layui-card-body { display: flex; align-items: flex-start; gap: 10px; padding: 12px 15px; color: #5f5f5f; }
        .kb-notice i { font-size: 18px; color: #ffb800; margin-top: 2px; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php
    $admin = auth('admin')->user();
    $canCreate = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.base.create'));
    $canEdit = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.base.edit'));
    $canDelete = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.base.delete'));
@endphp
<div class="pear-container">
    @if(! $aiAvailable && $aiReason !== '')
    <div class="layui-card kb-notice">
        <div class="layui-card-body">
            <i class="layui-icon layui-icon-tips"></i>
            <span>{{ $aiReason }} 当前知识库将以关键词模式工作：文档仍可保存并通过关键词检索命中，配置向量模型后可重建索引切换为语义检索。</span>
        </div>
    </div>
    @endif

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" action="" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline">
                        <input type="text" name="keyword" placeholder="名称 / 说明" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width: 140px;">
                        <select name="status">
                            <option value="">全部状态</option>
                            <option value="1">启用</option>
                            <option value="0">停用</option>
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
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn" data-permission="cmspro.knowledge.base.create">
                    <i class="layui-icon layui-icon-add-1"></i> 新增知识库
                </button>
            </div>
            @endif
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
    var searchForm = $('form[lay-filter="searchForm"]');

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

    function openForm(url, title) {
        layer.open({
            type: 2,
            title: title,
            area: ['575px', '480px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            end: function () { reloadList(); },
            content: url
        });
    }

    window.reloadList = function () { table.reload('table'); };

    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/knowledge/bases',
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
            { field: 'name', title: '名称', minWidth: 160, templet: function (d) { return escapeHtml(d.name); } },
            { field: 'description', title: '说明', minWidth: 220, templet: function (d) { return escapeHtml(d.description || '-'); } },
            { field: 'document_count', title: '文档数', width: 90, align: 'center' },
            { field: 'chunk_count', title: '片段数', width: 90, align: 'center' },
            { field: 'status', title: '状态', width: 90, align: 'center', templet: function (d) {
                return Number(d.status) === 1
                    ? '<span class="layui-badge layui-bg-green">启用</span>'
                    : '<span class="layui-badge layui-bg-gray">停用</span>';
            } },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 230, fixed: 'right', align: 'center', templet: function (d) {
                var html = '';
                html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" lay-event="docs">文档</button>';
                if (CAN_EDIT) {
                    html += '<button type="button" class="layui-btn layui-btn-xs" data-permission="cmspro.knowledge.base.edit" lay-event="edit">编辑</button>';
                    html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" data-permission="cmspro.knowledge.base.edit" lay-event="toggle">' + (Number(d.status) === 1 ? '停用' : '启用') + '</button>';
                }
                if (CAN_DELETE) {
                    html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-danger" data-permission="cmspro.knowledge.base.delete" lay-event="del">删除</button>';
                }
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
        openForm('/admin/cmspro/knowledge/create', '新增知识库');
    });

    table.on('tool(table)', function (obj) {
        var d = obj.data || {};

        if (obj.event === 'docs') {
            window.location.href = '/admin/cmspro/knowledge/documents?kb_id=' + encodeURIComponent(d.id);
            return;
        }

        if (obj.event === 'edit') {
            openForm('/admin/cmspro/knowledge/' + d.id + '/edit', '编辑知识库');
            return;
        }

        if (obj.event === 'toggle') {
            $.ajax({
                url: '/api/admin/cmspro/knowledge/bases/' + d.id + '/toggle',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.message || '状态已更新', { icon: 1, time: 1200 });
                        table.reload('table');
                    } else {
                        layer.msg(res.message || '操作失败', { icon: 2 });
                    }
                },
                error: apiError
            });
            return;
        }

        if (obj.event === 'del') {
            layer.confirm('确定删除知识库「' + escapeHtml(d.name) + '」？其下全部文档与向量索引将一并清理。', { icon: 3, title: '删除确认' }, function (index) {
                layer.close(index);
                $.ajax({
                    url: '/api/admin/cmspro/knowledge/bases/' + d.id,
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