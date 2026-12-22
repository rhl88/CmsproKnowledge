<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>应用设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; background: #f5f5f5; }
        *, *::before, *::after { box-sizing: border-box; }
        .pear-container { padding-bottom: 70px; }
        .setting-card { background: #fff; border-radius: var(--global-border-radius); padding: 0 15px 15px; }
        .setting-card .layui-tab { margin: 0; }
        .setting-card .layui-tab-title li { padding: 0 15px; }
        .setting-card .layui-tab-item { padding: 15px 0 0; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .save-bar { position: fixed; bottom: 0; left: 0; right: 0; height: 52px; background: #fff; border-top: 1px solid #e6e6e6; z-index: 999; text-align: right; }
        .save-bar .button-container { display: inline-block; padding-right: 15px; }
        .save-bar .button-container button { margin-left: 10px; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php
    $admin = auth('admin')->user();
    $canManage = $admin && ($admin->isSuperAdmin() || $admin->hasPermission('cmspro.knowledge.settings.manage'));
    $hasGroups = is_array($groupList) && count($groupList) > 0;
@endphp
<div class="pear-container">
    <div class="setting-card">
        @if(! $hasGroups)
            <div style="padding: 40px 0;text-align:center;color:#5f5f5f;">
                <i class="layui-icon layui-icon-set" style="display:block;font-size:48px;color:#5f5f5f;margin-bottom:10px;"></i>
                尚未初始化应用配置，请重新安装或升级应用后再试。
            </div>
        @else
        <form class="layui-form" lay-filter="settingsForm" onsubmit="return false;">
            <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                <ul class="layui-tab-title">
                    @foreach($groupList as $gi => $group)
                        <li class="@if($gi === 0) layui-this @endif">{{ $group['title'] }}</li>
                    @endforeach
                </ul>
                <div class="layui-tab-content">
                    @foreach($groupList as $gi => $group)
                    <div class="layui-tab-item @if($gi === 0) layui-show @endif">
                        @foreach($group['items'] as $item)
                            @php
                                $name = $item['name'];
                                $value = (string) ($item['value'] ?? '');
                                $type = $item['type'] ?? 'text';
                                $tips = (string) ($item['tips'] ?? '');
                            @endphp
                            <div class="layui-form-item">
                                <label class="layui-form-label">{{ $item['title'] }}@if($tips !== '')<i class="layui-icon layui-icon-tips field-tips" data-tips="{{ $tips }}"></i>@endif</label>
                                <div class="layui-input-block">
                                    @if($type === 'switch')
                                        <input type="checkbox" name="cfg_{{ $name }}" lay-skin="switch" lay-text="开启|关闭" data-config="{{ $name }}" data-type="switch" value="1" @if($value === '1') checked @endif @if(! $canManage) disabled @endif>
                                    @elseif($type === 'select')
                                        @php $options = is_array($item['options'] ?? null) ? $item['options'] : []; @endphp
                                        <select name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="select" lay-search @if(! $canManage) disabled @endif>
                                            @foreach($options as $optValue => $optLabel)
                                                <option value="{{ $optValue }}" @if((string) $optValue === $value) selected @endif>{{ $optLabel }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($type === 'textarea')
                                        <textarea name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="textarea" class="layui-textarea" style="min-height: 90px;" placeholder="请输入{{ $item['title'] }}" @if(! $canManage) readonly @endif>{{ $value }}</textarea>
                                    @elseif($type === 'number')
                                        <input type="number" name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="number" value="{{ $value }}" placeholder="请输入{{ $item['title'] }}" class="layui-input" autocomplete="off" @if(! $canManage) readonly @endif>
                                    @else
                                        <input type="text" name="cfg_{{ $name }}" data-config="{{ $name }}" data-type="text" value="{{ $value }}" placeholder="请输入{{ $item['title'] }}" class="layui-input" autocomplete="off" @if(! $canManage) readonly @endif>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @endforeach
                </div>
            </div>
        </form>
        @endif
    </div>
</div>

@if($hasGroups && $canManage)
<div class="save-bar">
    <div class="button-container">
        <button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="saveBtn" data-permission="cmspro.knowledge.settings.manage">
            <i class="layui-icon layui-icon-ok"></i> 保存设置
        </button>
    </div>
</div>
@endif

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'element'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    form.render();

    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    });
    $(document).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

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

    $('#saveBtn').on('click', function () {
        var configs = {};
        $('[data-config]').each(function () {
            var $el = $(this);
            var name = $el.data('config');
            var type = $el.data('type');
            if (type === 'switch') {
                configs[name] = $el.prop('checked') ? '1' : '0';
            } else {
                configs[name] = String($el.val() === null || $el.val() === undefined ? '' : $el.val());
            }
        });

        var $btn = $(this);
        if ($btn.hasClass('layui-btn-disabled')) { return; }
        $btn.addClass('layui-btn-disabled');
        var loading = layer.load(2);
        $.ajax({
            url: '/api/admin/cmspro/knowledge/settings/save',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({ configs: configs }),
            complete: function () { layer.close(loading); $btn.removeClass('layui-btn-disabled'); },
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(res.message || '设置已保存', { icon: 1, time: 1500 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 2500 });
                }
            },
            error: apiError
        });
    });
});
</script>
</body>
</html>