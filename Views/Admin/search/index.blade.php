<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>检索测试</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .search-notice { margin-bottom: 15px; }
        .search-notice .layui-card-body { display: flex; align-items: flex-start; gap: 10px; padding: 12px 15px; color: #5f5f5f; }
        .search-notice i { font-size: 18px; color: #ffb800; margin-top: 2px; }
        .result-meta { color: #5f5f5f; font-size: 13px; margin-bottom: 10px; line-height: 1.8; }
        .result-item { border: 1px solid #e6e6e6; border-radius: 4px; padding: 12px 15px; margin-bottom: 12px; background: #fff; }
        .result-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
        .result-title { font-weight: 600; color: #000; }
        .result-tags { color: #5f5f5f; font-size: 13px; white-space: nowrap; }
        .result-score { display: inline-block; margin-left: 8px; padding: 1px 8px; border-radius: 10px; background: #f5f5f5; color: #1e9fff; font-size: 12px; }
        .result-content { color: #5f5f5f; line-height: 1.8; white-space: pre-wrap; word-break: break-word; }
        .context-box { background: #f5f5f5; border: 1px solid #e6e6e6; border-radius: 4px; padding: 12px 15px; color: #5f5f5f; line-height: 1.8; white-space: pre-wrap; word-break: break-word; max-height: 320px; overflow-y: auto; margin: 0; font-family: inherit; font-size: 13px; }
        .empty-box { padding: 40px 0; text-align: center; color: #5f5f5f; }
        .empty-box i { display: block; font-size: 48px; margin-bottom: 10px; color: #5f5f5f; }
        .chat-wrap { display: flex; gap: 15px; align-items: flex-start; }
        .chat-side { width: 320px; flex: 0 0 320px; }
        .chat-main { flex: 1; min-width: 0; }
        .chat-main .layui-card-header { display: flex; align-items: center; justify-content: space-between; }
        .chat-messages { height: 360px; overflow-y: auto; padding: 12px; border: 1px solid #e6e6e6; border-radius: 4px; background: #f5f5f5; }
        .chat-empty { padding: 130px 0; text-align: center; color: #5f5f5f; }
        .chat-msg { display: flex; flex-direction: column; margin-bottom: 12px; }
        .chat-msg.user { align-items: flex-end; }
        .chat-msg-role { margin-bottom: 4px; color: #5f5f5f; font-size: 12px; }
        .chat-msg-bubble { max-width: 88%; padding: 10px 12px; border: 1px solid #e6e6e6; border-radius: 6px; background: #fff; color: #000; font-size: 13px; line-height: 1.8; white-space: pre-wrap; word-break: break-word; }
        .chat-msg.user .chat-msg-bubble { border-color: #1e9fff; background: #1e9fff; color: #fff; }
        .chat-msg-bubble p { margin: 0 0 8px; }
        .chat-msg-bubble p:last-child { margin-bottom: 0; }
        .chat-msg-bubble h1, .chat-msg-bubble h2, .chat-msg-bubble h3, .chat-msg-bubble h4 { margin: 10px 0 6px; color: #000; font-weight: 600; line-height: 1.5; }
        .chat-msg-bubble h1 { font-size: 18px; }
        .chat-msg-bubble h2 { font-size: 16px; }
        .chat-msg-bubble h3, .chat-msg-bubble h4 { font-size: 14px; }
        .chat-msg-bubble ul, .chat-msg-bubble ol { margin: 0 0 8px; padding-left: 20px; }
        .chat-msg-bubble li { margin-bottom: 4px; }
        .chat-msg-bubble code { padding: 1px 4px; border-radius: 3px; background: #f5f5f5; color: #000; font-family: Consolas, Monaco, monospace; font-size: 12px; }
        .chat-msg-bubble pre { margin: 0 0 8px; padding: 10px 12px; overflow-x: auto; border: 1px solid #e6e6e6; border-radius: 4px; background: #f5f5f5; }
        .chat-msg-bubble pre code { padding: 0; background: transparent; }
        .chat-msg-bubble blockquote { margin: 0 0 8px; padding: 4px 10px; border-left: 3px solid #e6e6e6; color: #5f5f5f; }
        .chat-msg-bubble table { width: 100%; margin: 0 0 8px; border-collapse: collapse; font-size: 12px; }
        .chat-msg-bubble th, .chat-msg-bubble td { padding: 6px 8px; border: 1px solid #e6e6e6; text-align: left; }
        .chat-msg-bubble th { background: #f5f5f5; font-weight: 600; }
        .chat-msg-bubble a { color: #1e9fff; word-break: break-all; }
        .chat-msg-meta { margin-top: 6px; color: #5f5f5f; font-size: 12px; }
        .chat-msg-notice { margin-top: 6px; color: #ff5722; font-size: 12px; }
        .chat-msg.pending .chat-msg-bubble { border-style: dashed; }
        .chat-progress { min-width: 200px; }
        .chat-progress-head { display: flex; align-items: center; gap: 8px; color: #5f5f5f; font-size: 13px; }
        .chat-typing { display: inline-flex; align-items: center; gap: 3px; }
        .chat-typing i { width: 5px; height: 5px; border-radius: 50%; background: #1e9fff; animation: chatTyping 1.2s infinite ease-in-out; }
        .chat-typing i:nth-child(2) { animation-delay: 0.15s; }
        .chat-typing i:nth-child(3) { animation-delay: 0.3s; }
        .chat-progress-text { color: #000; }
        .chat-progress-time { margin-left: auto; color: #5f5f5f; font-size: 12px; white-space: nowrap; }
        .chat-progress-steps { display: flex; flex-wrap: wrap; gap: 6px 12px; margin-top: 8px; }
        .chat-progress-step { display: inline-flex; align-items: center; gap: 5px; color: #5f5f5f; font-size: 12px; }
        .chat-progress-step::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: #e6e6e6; }
        .chat-progress-step.is-active { color: #1e9fff; }
        .chat-progress-step.is-active::before { background: #1e9fff; }
        .chat-progress-step.is-done { color: #16b777; }
        .chat-progress-step.is-done::before { background: #16b777; }
        .chat-progress-error { color: #ff5722; font-size: 13px; }
        @keyframes chatTyping {
            0%, 80%, 100% { transform: translateY(0); opacity: 0.35; }
            40% { transform: translateY(-4px); opacity: 1; }
        }
        .chat-refs { margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e6e6e6; }
        .chat-ref { margin-bottom: 6px; color: #5f5f5f; font-size: 12px; line-height: 1.7; }
        .chat-ref strong { color: #000; }
        .chat-input-row { display: flex; gap: 10px; align-items: flex-end; margin-top: 12px; }
        .chat-input-row textarea { flex: 1; min-height: 72px; resize: vertical; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; scroll-behavior: auto !important; }
        }
    </style>
    @include('cmspro.knowledge::Admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-tab layui-tab-brief" lay-filter="testTabs">
        <ul class="layui-tab-title">
            <li class="layui-this">检索测试</li>
            <li>对话测试</li>
        </ul>
        <div class="layui-tab-content">
            <div class="layui-tab-item layui-show">
    @if(! $aiAvailable && $aiReason !== '')
    <div class="layui-card search-notice">
        <div class="layui-card-body">
            <i class="layui-icon layui-icon-tips"></i>
            <span>{{ $aiReason }} 自动模式将自动降级为关键词检索，仍可查询已保存的文档内容。</span>
        </div>
    </div>
    @endif

    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" onsubmit="return false;">
                <div class="layui-form-item">
                    <label class="layui-form-label">检索方式<i class="layui-icon layui-icon-tips field-tips" data-tips="自动：优先向量检索，缺少向量模型或向量调用失败时自动降级为关键词检索；关键词：直接按标题与正文关键词匹配，不依赖向量模型"></i></label>
                    <div class="layui-input-block">
                        <select name="mode">
                            <option value="auto">自动（优先向量，缺失时关键词）</option>
                            <option value="keyword">仅关键词检索</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">知识库<i class="layui-icon layui-icon-tips field-tips" data-tips="选择一个知识库进行检索；未选择「全部启用知识库」时会逐个知识库召回后合并结果"></i></label>
                    <div class="layui-input-block">
                        <select name="kb_id" lay-search>
                            <option value="">全部启用知识库</option>
                            @foreach($bases as $base)
                                <option value="{{ $base['id'] }}">{{ $base['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">问题<i class="layui-icon layui-icon-tips field-tips" data-tips="输入自然语言问题或关键词，系统会按向量相似度（以及可选的重排设置）返回最相关的片段"></i></label>
                    <div class="layui-input-block">
                        <textarea name="query" placeholder="例如：公众号自动回复的素材从哪里来？" class="layui-textarea" style="min-height: 90px;" maxlength="1000"></textarea>
                    </div>
                </div>
                <div class="layui-form-item" style="margin-bottom: 0;">
                    <div class="layui-input-block">
                        <button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="searchBtn">
                            <i class="layui-icon layui-icon-search"></i> 开始检索
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div id="resultArea">
                <div class="empty-box">
                    <i class="layui-icon layui-icon-search"></i>
                    输入问题并点击「开始检索」，这里会展示命中的知识片段与拼装上下文
                </div>
            </div>
        </div>
    </div>
            </div>

            <div class="layui-tab-item">
                @if(! $chatAiAvailable && $chatAiReason !== '')
                <div class="layui-card search-notice">
                    <div class="layui-card-body">
                        <i class="layui-icon layui-icon-tips"></i>
                        <span>{{ $chatAiReason }} 对话测试需要 AI 基座语言模型支持，配置后即可测试真实问答效果。</span>
                    </div>
                </div>
                @endif

                <div class="chat-wrap">
                    <div class="layui-card chat-side">
                        <div class="layui-card-header">对话设置</div>
                        <div class="layui-card-body">
                            <form class="layui-form" lay-filter="chatForm" onsubmit="return false;">
                                <div class="layui-form-item">
                                    <label class="layui-form-label">知识库</label>
                                    <div class="layui-input-block">
                                        <select name="chat_kb_id" lay-search>
                                            <option value="">全部启用知识库</option>
                                            @foreach($bases as $base)
                                                <option value="{{ $base['id'] }}">{{ $base['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="layui-form-item">
                                    <label class="layui-form-label">对接机制</label>
                                    <div class="layui-input-block">
                                        <select name="chat_mode">
                                            <option value="prefetch">预检索（先检索再拼入提示词）</option>
                                            <option value="tools">工具调用（模型按需检索）</option>
                                            <option value="off">关闭知识库（普通 AI 对话）</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="layui-form-item">
                                    <label class="layui-form-label">回答模型</label>
                                    <div class="layui-input-block">
                                        <select name="chat_model" lay-search>
                                            @foreach($chatModels as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="layui-form-item" style="margin-bottom: 0;">
                                    <label class="layui-form-label">系统提示词</label>
                                    <div class="layui-input-block">
                                        <textarea name="chat_system_prompt" class="layui-textarea" placeholder="留空使用内置知识库问答提示词" maxlength="2000" style="min-height: 110px;"></textarea>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="layui-card chat-main">
                        <div class="layui-card-header">
                            <span>对话测试</span>
                            <button type="button" class="layui-btn layui-btn-xs layui-btn-primary" id="chatClearBtn">清空对话</button>
                        </div>
                        <div class="layui-card-body">
                            <div id="chatMessages" class="chat-messages">
                                <div class="chat-empty">输入问题并点击「发送」，这里会展示 AI 真实回复、检索方式与命中的参考资料</div>
                            </div>
                            <div class="chat-input-row">
                                <textarea id="chatInput" class="layui-textarea" placeholder="输入要测试的问题，Ctrl + Enter 发送" maxlength="2000"></textarea>
                                <button type="button" class="layui-btn layui-btn-normal" id="chatSendBtn">
                                    <i class="layui-icon layui-icon-release"></i> 发送
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/marked/marked.min.js') }}"></script>
<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['element', 'form', 'layer', 'jquery'], function () {
    var element = layui.element, form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    var DEFAULT_LIMIT = {{ (int) $defaultLimit }};

    form.render('select');

    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    });
    $(document).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    function escapeHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function sanitizeHtml(html) {
        var template = document.createElement('template');
        template.innerHTML = html;
        var allowed = {
            P: 1, BR: 1, H1: 1, H2: 1, H3: 1, H4: 1, H5: 1, H6: 1,
            STRONG: 1, B: 1, EM: 1, I: 1, DEL: 1, CODE: 1, PRE: 1,
            UL: 1, OL: 1, LI: 1, BLOCKQUOTE: 1, HR: 1,
            TABLE: 1, THEAD: 1, TBODY: 1, TR: 1, TH: 1, TD: 1, A: 1
        };
        var walk = function (node) {
            var children = Array.prototype.slice.call(node.childNodes);
            children.forEach(function (child) {
                if (child.nodeType !== 1) { return; }
                var tag = child.tagName;
                if (!allowed[tag]) {
                    var text = document.createTextNode(child.textContent || '');
                    node.replaceChild(text, child);
                    return;
                }
                if (tag === 'A') {
                    var href = child.getAttribute('href') || '';
                    var safe = /^(https?:\/\/|mailto:|\/)/i.test(href);
                    Array.prototype.slice.call(child.attributes).forEach(function (attr) {
                        child.removeAttribute(attr.name);
                    });
                    if (safe) {
                        child.setAttribute('href', href);
                        child.setAttribute('target', '_blank');
                        child.setAttribute('rel', 'noopener noreferrer');
                    }
                } else if (tag === 'TH' || tag === 'TD') {
                    var align = child.getAttribute('align') || '';
                    Array.prototype.slice.call(child.attributes).forEach(function (attr) {
                        child.removeAttribute(attr.name);
                    });
                    if (/^(left|center|right)$/i.test(align)) { child.setAttribute('align', align); }
                } else if (tag === 'CODE') {
                    var lang = child.getAttribute('class') || '';
                    Array.prototype.slice.call(child.attributes).forEach(function (attr) {
                        child.removeAttribute(attr.name);
                    });
                    if (/^language-[a-z0-9_+-]+$/i.test(lang)) { child.setAttribute('class', lang); }
                } else {
                    Array.prototype.slice.call(child.attributes).forEach(function (attr) {
                        child.removeAttribute(attr.name);
                    });
                }
                walk(child);
            });
        };
        walk(template.content);
        return template.innerHTML;
    }

    function renderMarkdown(text) {
        if (!window.marked || typeof window.marked.parse !== 'function') {
            return escapeHtml(text);
        }
        try {
            return sanitizeHtml(window.marked.parse(String(text === null || text === undefined ? '' : text), { gfm: true, breaks: true }));
        } catch (e) {
            return escapeHtml(text);
        }
    }

    function apiErrorMessage(xhr) {
        var res = (xhr && xhr.responseJSON) || {};
        var msg = res.message || '请求失败';
        if (res.data && typeof res.data === 'object' && !Array.isArray(res.data)) {
            var keys = Object.keys(res.data);
            if (keys.length) {
                var v = res.data[keys[0]];
                msg = Array.isArray(v) ? v[0] : v;
            }
        }
        return msg;
    }

    function apiError(xhr) {
        if (xhr.status === 401) { return; }
        layer.msg(apiErrorMessage(xhr), { icon: 2, time: 3000 });
    }

    function renderResult(data) {
        var items = data && Array.isArray(data.items) ? data.items : [];
        var modeLabel = data && data.mode === 'vector' ? '向量检索' : (data && data.mode === 'keyword' ? '关键词检索' : '未执行检索');
        var metaHtml = '<div class="result-meta">检索方式：' + modeLabel + ' · 命中 ' + Number(data && data.count || 0) + ' 个片段，耗时 ' + Number(data && data.took_ms || 0) + ' ms';
        if (data && data.fallback_reason) {
            metaHtml += '<br>降级说明：' + escapeHtml(data.fallback_reason);
        }
        if (data && Array.isArray(data.keyword_terms) && data.keyword_terms.length) {
            metaHtml += '<br>匹配词：' + escapeHtml(data.keyword_terms.join('、'));
        }
        metaHtml += '</div>';
        var html = metaHtml;

        if (!items.length) {
            html += '<div class="empty-box"><i class="layui-icon layui-icon-template-1"></i>没有命中任何知识片段，可尝试调整问题、降低最低相似度或先为知识库添加文档</div>';
            $('#resultArea').html(html);
            return;
        }

        items.forEach(function (item, index) {
            html += '<div class="result-item">';
            html += '<div class="result-head">';
            html += '<div class="result-title">' + (index + 1) + '. ' + escapeHtml(item.title || '未命名片段') + '<span class="result-score">' + Number(item.score || 0).toFixed(4) + '</span></div>';
            html += '<div class="result-tags">' + escapeHtml(item.kb_name || '') + (item.document_id ? ' · 文档 #' + Number(item.document_id) : '') + '</div>';
            html += '</div>';
            html += '<div class="result-content">' + escapeHtml(item.content || '') + '</div>';
            html += '</div>';
        });

        if (data && data.context) {
            html += '<div class="result-meta" style="margin-top: 15px;">拼装上下文预览（可直接交给 AI 作为参考资料）</div>';
            html += '<pre class="context-box">' + escapeHtml(data.context) + '</pre>';
        }

        $('#resultArea').html(html);
    }

    $('#searchBtn').on('click', function () {
        var query = $.trim($('textarea[name="query"]').val() || '');
        if (!query) {
            layer.msg('请输入检索内容', { icon: 0 });
            return;
        }

        var kbId = parseInt($('select[name="kb_id"]').val(), 10) || 0;
        var searchMode = $('select[name="mode"]').val() || 'auto';
        var payload = {
            query: query,
            kb_ids: kbId ? [kbId] : [],
            limit: DEFAULT_LIMIT,
            mode: searchMode
        };

        var $btn = $(this);
        if ($btn.hasClass('layui-btn-disabled')) { return; }
        $btn.addClass('layui-btn-disabled');
        var loading = layer.load(2);
        $.ajax({
            url: '/api/admin/cmspro/knowledge/search',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            complete: function () { layer.close(loading); $btn.removeClass('layui-btn-disabled'); },
            success: function (res) {
                if (res.code === 0) {
                    renderResult(res.data || {});
                } else {
                    layer.msg(res.message || '检索失败', { icon: 2, time: 3000 });
                }
            },
            error: apiError
        });
    });

    $('textarea[name="query"]').on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            $('#searchBtn').trigger('click');
        }
    });

    var chatHistory = [];
    var chatModeLabels = { prefetch: '预检索', tools: '工具调用', off: '关闭知识库' };
    var retrievalLabels = { vector: '向量检索', keyword: '关键词检索', none: '未检索' };
    var chatSending = false;
    var chatSeq = 0;
    var currentChatPending = null;
    var CHAT_SEND_HTML = '<i class="layui-icon layui-icon-release"></i> 发送';
    var CHAT_SENDING_HTML = '<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 生成中';

    function chatMetaText(data) {
        var knowledge = data.knowledge || {};
        var parts = [];
        parts.push('机制：' + (chatModeLabels[data.mode] || data.mode || '-'));
        parts.push('检索：' + (retrievalLabels[knowledge.retrieval_mode] || knowledge.retrieval_mode || '未检索'));
        parts.push('命中 ' + Number(knowledge.count || 0) + ' 条资料');
        if (knowledge.calls && knowledge.calls.length) {
            parts.push('工具调用 ' + knowledge.calls.length + ' 次');
        }
        parts.push('用时 ' + Number(data.took_ms || 0) + ' ms');
        return parts.join(' · ');
    }

    function scrollChatToBottom() {
        var $box = $('#chatMessages');
        $box.scrollTop($box.prop('scrollHeight'));
    }

    function buildChatMessage(role, text, data) {
        var $msg = $('<div class="chat-msg ' + (role === 'user' ? 'user' : 'assistant') + '"></div>');
        $msg.append('<div class="chat-msg-role">' + (role === 'user' ? '我' : 'AI 助手') + '</div>');
        $msg.append('<div class="chat-msg-bubble">' + (role === 'assistant' ? renderMarkdown(text || '') : escapeHtml(text || '')) + '</div>');

        if (role === 'assistant' && data) {
            $msg.append('<div class="chat-msg-meta">' + escapeHtml(chatMetaText(data)) + '</div>');
            if (data.notice) {
                $msg.append('<div class="chat-msg-notice"><i class="layui-icon layui-icon-tips"></i> ' + escapeHtml(data.notice) + '</div>');
            }
            if (data.knowledge && data.knowledge.error) {
                $msg.append('<div class="chat-msg-notice"><i class="layui-icon layui-icon-tips"></i> 检索失败：' + escapeHtml(data.knowledge.error) + '</div>');
            }
            var knowledge = data.knowledge || {};
            var html = '';
            if (knowledge.calls && knowledge.calls.length) {
                knowledge.calls.forEach(function (call) {
                    html += '<div class="chat-ref"><strong>工具调用</strong> ' + escapeHtml(call.name || 'knowledge_search')
                        + ' · 检索词：' + escapeHtml(call.query || '-')
                        + ' · 命中 ' + Number(call.count || 0) + ' 条</div>';
                });
            }
            if (knowledge.items && knowledge.items.length) {
                knowledge.items.forEach(function (item, index) {
                    var snippet = String(item.content || '');
                    if (snippet.length > 160) { snippet = snippet.slice(0, 160) + '…'; }
                    html += '<div class="chat-ref"><strong>' + (index + 1) + '. ' + escapeHtml(item.title || '未命名片段') + '</strong>'
                        + ' · ' + escapeHtml(item.kb_name || '')
                        + ' · 分数 ' + Number(item.score || 0).toFixed(4)
                        + '<br>' + escapeHtml(snippet) + '</div>';
                });
            }
            if (knowledge.fallback_reason) {
                html += '<div class="chat-ref">降级说明：' + escapeHtml(knowledge.fallback_reason) + '</div>';
            }
            if (html) {
                $msg.append('<div class="chat-refs">' + html + '</div>');
            }
        }

        return $msg;
    }

    function appendChatMessage(role, text, data) {
        var $box = $('#chatMessages');
        $box.find('.chat-empty').remove();
        var $msg = buildChatMessage(role, text, data);
        $box.append($msg);
        scrollChatToBottom();
        return $msg;
    }

    function chatProgressPlan(mode) {
        if (mode === 'tools') {
            return {
                labels: ['理解问题', '调用知识库工具', '生成回复'],
                statuses: ['正在理解你的问题…', 'AI 正在思考并调用知识库工具…', '正在整理工具结果并生成回复…'],
                delays: [500, 1800]
            };
        }
        if (mode === 'off') {
            return {
                labels: ['理解问题', '调用 AI 模型', '生成回复'],
                statuses: ['正在理解你的问题…', '正在调用 AI 模型…', 'AI 正在生成回复…'],
                delays: [400, 1300]
            };
        }
        return {
            labels: ['理解问题', '检索知识库', '生成回复'],
            statuses: ['正在理解你的问题…', '正在检索知识库…', '正在整理资料并生成回复…'],
            delays: [500, 1800]
        };
    }

    function createChatPending(mode) {
        var plan = chatProgressPlan(mode);
        var $box = $('#chatMessages');
        $box.find('.chat-empty').remove();

        var stepsHtml = '';
        plan.labels.forEach(function (label, index) {
            stepsHtml += '<span class="chat-progress-step' + (index === 0 ? ' is-active' : '') + '">' + escapeHtml(label) + '</span>';
        });

        var $msg = $('<div class="chat-msg assistant pending"></div>');
        $msg.append('<div class="chat-msg-role">AI 助手</div>');
        $msg.append(
            '<div class="chat-msg-bubble">' +
                '<div class="chat-progress">' +
                    '<div class="chat-progress-head">' +
                        '<span class="chat-typing"><i></i><i></i><i></i></span>' +
                        '<span class="chat-progress-text">' + escapeHtml(plan.statuses[0]) + '</span>' +
                        '<span class="chat-progress-time">0.0s</span>' +
                    '</div>' +
                    '<div class="chat-progress-steps">' + stepsHtml + '</div>' +
                '</div>' +
            '</div>'
        );
        $box.append($msg);
        scrollChatToBottom();

        var stopped = false;
        var startedAt = Date.now();
        var $steps = $msg.find('.chat-progress-step');
        var $text = $msg.find('.chat-progress-text');
        var $time = $msg.find('.chat-progress-time');

        function setStage(index) {
            if (stopped || index >= plan.statuses.length) { return; }
            $text.text(plan.statuses[index]);
            $steps.removeClass('is-active is-done').each(function (i) {
                if (i < index) {
                    $(this).addClass('is-done');
                } else if (i === index) {
                    $(this).addClass('is-active');
                }
            });
        }

        var timers = plan.delays.map(function (delay, index) {
            return setTimeout(function () { setStage(index + 1); }, delay);
        });
        var tick = setInterval(function () {
            if (stopped) { return; }
            $time.text(((Date.now() - startedAt) / 1000).toFixed(1) + 's');
        }, 100);

        return {
            $el: $msg,
            stop: function () {
                if (stopped) { return; }
                stopped = true;
                clearInterval(tick);
                timers.forEach(function (timer) { clearTimeout(timer); });
            },
            complete: function (answer, data) {
                this.stop();
                $msg.replaceWith(buildChatMessage('assistant', answer, data));
                scrollChatToBottom();
            },
            fail: function (message) {
                this.stop();
                $msg.removeClass('pending');
                $msg.find('.chat-msg-bubble').html('<div class="chat-progress-error"><i class="layui-icon layui-icon-tips"></i> ' + escapeHtml(message || '生成失败，请稍后重试') + '</div>');
                scrollChatToBottom();
            }
        };
    }

    function resetChat() {
        chatSeq++;
        chatSending = false;
        if (currentChatPending) {
            currentChatPending.stop();
            currentChatPending = null;
        }
        chatHistory = [];
        $('#chatSendBtn').removeClass('layui-btn-disabled').html(CHAT_SEND_HTML);
        $('#chatMessages').html('<div class="chat-empty">输入问题并点击「发送」，这里会展示 AI 真实回复、检索方式与命中的参考资料</div>');
    }

    function sendChat() {
        var $input = $('#chatInput');
        var message = $.trim($input.val() || '');
        if (!message) {
            layer.msg('请输入要测试的问题', { icon: 0 });
            return;
        }

        var $btn = $('#chatSendBtn');
        if (chatSending) { return; }

        var kbId = parseInt($('select[name="chat_kb_id"]').val(), 10) || 0;
        var mode = $('select[name="chat_mode"]').val() || 'prefetch';
        var payload = {
            message: message,
            kb_ids: kbId ? [kbId] : [],
            mode: mode,
            model: $('select[name="chat_model"]').val() || '',
            system_prompt: $.trim($('textarea[name="chat_system_prompt"]').val() || ''),
            history: chatHistory.slice(-12)
        };

        chatSending = true;
        var seq = ++chatSeq;
        $btn.addClass('layui-btn-disabled').html(CHAT_SENDING_HTML);
        appendChatMessage('user', message);
        $input.val('');
        currentChatPending = createChatPending(mode);

        $.ajax({
            url: '/api/admin/cmspro/knowledge/chat',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (res) {
                if (seq !== chatSeq) { return; }
                if (res.code === 0) {
                    var data = res.data || {};
                    chatHistory.push({ role: 'user', content: message });
                    chatHistory.push({ role: 'assistant', content: data.answer || '' });
                    if (currentChatPending) {
                        currentChatPending.complete(data.answer || '', data);
                        currentChatPending = null;
                    }
                } else {
                    var errorMessage = res.message || '对话失败';
                    if (currentChatPending) {
                        currentChatPending.fail(errorMessage);
                        currentChatPending = null;
                    }
                    layer.msg(errorMessage, { icon: 2, time: 3000 });
                }
            },
            error: function (xhr) {
                if (seq !== chatSeq) { return; }
                var errorMessage = xhr.status === 401 ? '登录已过期，请重新登录' : apiErrorMessage(xhr);
                if (currentChatPending) {
                    currentChatPending.fail(errorMessage);
                    currentChatPending = null;
                }
                apiError(xhr);
            },
            complete: function () {
                if (seq !== chatSeq) { return; }
                chatSending = false;
                $btn.removeClass('layui-btn-disabled').html(CHAT_SEND_HTML);
            }
        });
    }

    $('#chatSendBtn').on('click', sendChat);
    $('#chatClearBtn').on('click', resetChat);
    $('#chatInput').on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            sendChat();
        }
    });
});
</script>
</body>
</html>