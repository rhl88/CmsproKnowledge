<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document ? ($document->isReadOnly() ? '查看文档' : '编辑文档') : '新增文档' }}</title>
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
        .status-line { line-height: 38px; color: #5f5f5f; font-size: 13px; }
        .status-line .err { color: #ff5722; }
        .readonly-tip { display: inline-block; margin-right: 12px; font-size: 12px; color: #ff5722; vertical-align: middle; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
@php
    $isEdit = $document !== null;
    $isReadOnly = $isEdit && $document->isReadOnly();
@endphp
<form class="layui-form" lay-filter="docForm" onsubmit="return false;">
    <div class="form-body">
        <div class="layui-form-item">
            <label class="layui-form-label">知识库<i class="layui-icon layui-icon-tips field-tips" data-tips="选择文档归属的知识库；切换知识库后会自动清理旧集合中的向量片段并重新索引"></i></label>
            <div class="layui-input-block">
                <select name="kb_id" lay-verify="required" lay-reqtext="请选择知识库" @if($isReadOnly) disabled @endif>
                    <option value="">请选择知识库</option>
                    @foreach($bases as $base)
                        <option value="{{ $base['id'] }}" @if((int) $defaultKbId === (int) $base['id']) selected @endif>{{ $base['name'] }}@if((int) $base['status'] !== 1)（已停用）@endif</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">标题<i class="layui-icon layui-icon-tips field-tips" data-tips="文档标题，最多 200 个字；会作为检索片段标题返回，建议写清主题"></i></label>
            <div class="layui-input-block">
                <input type="text" name="title" value="{{ $document->title ?? '' }}" lay-verify="required" lay-reqtext="请输入文档标题" placeholder="例如：退换货政策说明" maxlength="200" class="layui-input" autocomplete="off" @if($isReadOnly) readonly @endif>
            </div>
        </div>
        @if($isReadOnly)
        <div class="layui-form-item">
            <label class="layui-form-label">源文档</label>
            <div class="layui-input-block">
                <div class="status-line">{{ $document->file_name }}</div>
            </div>
        </div>
        @endif
        <div class="layui-form-item">
            <label class="layui-form-label">正文<i class="layui-icon layui-icon-tips field-tips" data-tips="支持纯文本、Markdown、HTML；保存后按设置中的切片长度自动切分并向量化，长文档处理可能需要几秒"></i></label>
            <div class="layui-input-block">
                <textarea name="content" lay-verify="required" lay-reqtext="请输入文档正文" placeholder="粘贴或输入文档正文内容" class="layui-textarea" style="min-height: 330px;" maxlength="500000" @if($isReadOnly) readonly @endif>{{ $document->content ?? '' }}</textarea>
            </div>
        </div>
        @if($isEdit)
        <div class="layui-form-item">
            <label class="layui-form-label">索引状态</label>
            <div class="layui-input-block">
                <div class="status-line">
                    {{ $document->status_label }} · 片段 {{ (int) $document->chunk_count }} 个 · 字符 {{ (int) $document->char_count }} 个
                    @if($document->status === 'failed' || $document->status === 'source_missing')
                        <div class="err">失败原因：{{ $document->error_message }}</div>
                    @elseif($document->status === 'keyword')
                        <div>关键词说明：{{ $document->error_message }}</div>
                    @endif
                </div>
            </div>
        </div>
        @endif
    </div>
    <div class="bottom">
        <div class="button-container">
            @if($isReadOnly)
                @php
                    $readonlySource = (string) $document->source_type === 'content' ? '内容管理' : 'Markdown 文档应用';
                @endphp
                <span class="readonly-tip">同步文档为只读，修改请回 {{ $readonlySource }}</span>
                <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="closeBtn">关闭</button>
            @else
                <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save">保存</button>
            @endif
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
    var EDIT_ID = {{ $isEdit ? (int) $document->id : 0 }};

    form.render();

    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    });
    $(document).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    $('#closeBtn').on('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        if (index) { parent.layer.close(index); }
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
        layer.msg(msg, { icon: 2, time: 3000 });
    }

    form.on('submit(save)', function (data) {
        var f = data.field;
        var payload = {
            kb_id: parseInt(f.kb_id, 10) || 0,
            title: $.trim(f.title || ''),
            content: f.content || ''
        };
        if (!payload.kb_id) {
            layer.msg('请选择知识库', { icon: 0 });
            return false;
        }
        if (!payload.title) {
            layer.msg('请输入文档标题', { icon: 0 });
            return false;
        }
        if (!$.trim(payload.content)) {
            layer.msg('请输入文档正文', { icon: 0 });
            return false;
        }

        var url = IS_EDIT ? '/api/admin/cmspro/knowledge/documents/' + EDIT_ID : '/api/admin/cmspro/knowledge/documents';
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
                    var ok = res.data && res.data.status === 'ready';
                    layer.msg(res.message || '保存成功', { icon: ok ? 1 : 0, time: ok ? 1000 : 2500 }, function () {
                        var index = parent.layer.getFrameIndex(window.name);
                        if (index) { parent.layer.close(index); }
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 3000 });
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