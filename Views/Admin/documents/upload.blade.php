<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>上传文档</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        .upload-body { padding: 20px 15px 15px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .upload-btn-wrap { margin-left: 110px; padding: 8px 0; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
<div class="upload-body">
    <form class="layui-form" lay-filter="uploadForm" onsubmit="return false;">
        <div class="layui-form-item">
            <label class="layui-form-label">知识库</label>
            <div class="layui-input-block">
                <select name="kb_id" lay-filter="kbSelect">
                    <option value="">请选择知识库</option>
                    @foreach($bases as $base)
                        <option value="{{ $base['id'] }}" @if((int) $defaultKbId === (int) $base['id']) selected @endif>{{ $base['name'] }}@if((int) $base['status'] !== 1)（已停用）@endif</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">文件<i class="layui-icon layui-icon-tips field-tips" data-tips="支持 {{ implode(' / ', $allowedExtensions) }} 文本格式，单个文件不超过 {{ (int) ($maxFileBytes / 1048576) }}MB；支持一次选择多个文件，上传后自动提取文本、切片并索引，文档标题取文件名"></i></label>
            <div class="layui-input-block">
                <div class="upload-btn-wrap" id="uploadBtnWrap">
                    <button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="uploadPick">
                        <i class="layui-icon layui-icon-upload"></i> 选择文件并上传（可多选）
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'upload'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery, upload = layui.upload;
    var CSRF = '{{ csrf_token() }}';
    var EXTS = @json(implode('|', $allowedExtensions));
    var loading = null;
    var successCount = 0;
    var failCount = 0;
    var failMessages = [];

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': CSRF },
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
        layer.msg(msg, { icon: 2, time: 3000 });
    }

    function closeSelf() {
        var index = parent.layer.getFrameIndex(window.name);
        if (index) { parent.layer.close(index); }
    }

    function initUpload() {
        var kbId = parseInt($('select[name="kb_id"]').val(), 10) || 0;
        $('#uploadBtnWrap').html('<button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="uploadPick"><i class="layui-icon layui-icon-upload"></i> 选择文件并上传（可多选）</button>');

        upload.render({
            elem: '#uploadPick',
            url: '/api/admin/cmspro/knowledge/documents/upload',
            accept: 'file',
            exts: EXTS,
            multiple: true,
            size: 5120,
            headers: { 'X-CSRF-TOKEN': CSRF },
            data: { kb_id: kbId },
            choose: function () {
                successCount = 0;
                failCount = 0;
                failMessages = [];
            },
            before: function () {
                if (!kbId) {
                    layer.msg('请先选择知识库', { icon: 0 });
                    return false;
                }
                loading = layer.load(2);
                return true;
            },
            done: function (res) {
                if (res && res.code === 0) {
                    successCount++;
                } else {
                    failCount++;
                    failMessages.push((res && res.message) || '上传失败');
                }
            },
            allDone: function () {
                if (loading !== null) { layer.close(loading); loading = null; }
                if (failCount === 0) {
                    layer.msg('上传成功，共 ' + successCount + ' 个文档', { icon: 1, time: 1200 }, function () {
                        closeSelf();
                    });
                    return;
                }

                if (successCount > 0 && parent.reloadList) {
                    parent.reloadList();
                }
                var summary = successCount === 0 && failMessages.length
                    ? failMessages[0]
                    : '上传完成：成功 ' + successCount + ' 个，失败 ' + failCount + ' 个' + (failMessages.length ? '（' + failMessages[0] + '）' : '');
                layer.msg(summary, { icon: 2, time: 4000 });
            },
            error: function (index, uploadObj, responseText, xhr) {
                failCount++;
                var res = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                if (!res && responseText) {
                    try { res = JSON.parse(responseText); } catch (e) { res = null; }
                }
                failMessages.push((res && res.message) || '上传失败');
            }
        });
    }

    form.on('select(kbSelect)', function () {
        initUpload();
    });

    initUpload();
});
</script>
</body>
</html>