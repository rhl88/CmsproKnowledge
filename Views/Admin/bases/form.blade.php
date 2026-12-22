<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $base ? '编辑知识库' : '新增知识库' }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; }
        *, *::before, *::after { box-sizing: border-box; }
        .layui-form { height: 100%; }
        .layui-form > .form-body { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .meta-text { color: #5f5f5f; font-size: 13px; line-height: 38px; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php $isEdit = $base !== null; @endphp
<form class="layui-form" lay-filter="baseForm" onsubmit="return false;">
    <div class="form-body">
        <div class="layui-form-item">
            <label class="layui-form-label">名称<i class="layui-icon layui-icon-tips field-tips" data-tips="知识库名称，最多 100 个字；用于后台识别与检索时选择"></i></label>
            <div class="layui-input-block">
                <input type="text" name="name" value="{{ $base->name ?? '' }}" lay-verify="required" lay-reqtext="请输入知识库名称" placeholder="例如：产品使用手册" maxlength="100" class="layui-input" autocomplete="off">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">说明<i class="layui-icon layui-icon-tips field-tips" data-tips="选填，最多 500 个字；说明该知识库收录的资料范围，方便团队协作维护"></i></label>
            <div class="layui-input-block">
                <textarea name="description" maxlength="500" placeholder="选填，简述这个知识库包含哪些资料" class="layui-textarea" style="min-height: 110px;">{{ $base->description ?? '' }}</textarea>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <select name="status">
                    <option value="1" @if(! $isEdit || (int) $base->status === 1) selected @endif>启用</option>
                    <option value="0" @if($isEdit && (int) $base->status === 0) selected @endif>停用</option>
                </select>
            </div>
        </div>
        @if($isEdit)
        <div class="layui-form-item">
            <label class="layui-form-label">集合标识</label>
            <div class="layui-input-block">
                <div class="meta-text">{{ $base->collection }}</div>
            </div>
        </div>
        @endif
    </div>
    <div class="bottom">
        <div class="button-container">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save">保存</button>
        </div>
    </div>
</form>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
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

    var IS_EDIT = {{ $isEdit ? 'true' : 'false' }};
    var EDIT_ID = {{ $isEdit ? (int) $base->id : 0 }};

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

    form.on('submit(save)', function (data) {
        var f = data.field;
        var payload = {
            name: $.trim(f.name || ''),
            description: $.trim(f.description || ''),
            status: parseInt(f.status, 10) === 0 ? 0 : 1
        };
        if (!payload.name) {
            layer.msg('请输入知识库名称', { icon: 0 });
            return false;
        }

        var url = IS_EDIT ? '/api/admin/cmspro/knowledge/bases/' + EDIT_ID : '/api/admin/cmspro/knowledge/bases';
        var $btn = $('button[lay-filter="save"]');
        if ($btn.hasClass('layui-btn-disabled')) { return false; }
        $btn.addClass('layui-btn-disabled');
        var loading = layer.load(2);
        $.ajax({
            url: url,
            type: IS_EDIT ? 'PUT' : 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            complete: function () { layer.close(loading); $btn.removeClass('layui-btn-disabled'); },
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(res.message || '保存成功', { icon: 1, time: 1000 }, function () {
                        var index = parent.layer.getFrameIndex(window.name);
                        if (index) { parent.layer.close(index); }
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 2500 });
                }
            },
            error: apiError
        });
        return false;
    });
});
</script>
</body>
</html>