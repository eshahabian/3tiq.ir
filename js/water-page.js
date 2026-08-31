/**
 * Rivers & waterfalls page — filter by type, province, search, map modal.
 */
(function () {
    'use strict';

    var allFeatures = [];
    var modalMap = null;
    var modalMarker = null;

    function tr(k, fb) {
        return window.I18n ? I18n.t(k) : fb;
    }

    function displayName(f) {
        return window.I18n && I18n.isEn() && f.nameEn ? f.nameEn : f.name;
    }

    function escapeAttr(s) {
        return String(s).replace(/"/g, '&quot;');
    }

    function typeLabel(type) {
        if (type === 'waterfall') {
            return tr('water.typeWaterfall', 'آبشار');
        }
        return tr('water.typeRiver', 'رودخانه');
    }

    function cardImage(f) {
        var name = displayName(f);
        if (f.image) {
            return '<div class="wf-card-img"><img src="' + f.image + '" alt="' + escapeAttr(name) + '" loading="lazy"></div>';
        }
        return '';
    }

    function rankBadge(f) {
        if (!f.topRank) return '';
        var medals = { 1: '🥇', 2: '🥈', 3: '🥉' };
        return '<span class="wf-rank-badge">' + (medals[f.topRank] || ('#' + f.topRank)) + '</span>';
    }

    function heightMeta(f) {
        if (f.type !== 'waterfall' || !f.height) return '';
        return '<div><span class="wf-meta-label">' + tr('water.height', 'ارتفاع') + '</span><span class="wf-meta-value">' + f.height + ' ' + tr('peaks.meters', 'متر') + '</span></div>';
    }

    function mapButton(f, name) {
        if (f.lat == null || f.lng == null) return '';
        return '<div class="wf-card-foot">' +
            '<button type="button" class="wf-map-btn" data-lat="' + f.lat + '" data-lng="' + f.lng + '" data-name="' + escapeAttr(name) + '">' +
            tr('ph.card.mapBtn', 'مشاهده روی نقشه ↗') +
            '</button></div>';
    }

    function peakLinks(f) {
        if (!f.nearbyPeaks || !f.nearbyPeaks.length) return '';
        var links = f.nearbyPeaks.map(function (slug) {
            return '<a href="peaks/' + slug + '.html" class="wf-peak-link">⛰ ' + slug + '</a>';
        }).join(' ');
        return '<div class="wf-peaks">' + links + '</div>';
    }

    function buildCard(f, i) {
        var name = displayName(f);
        return '<article class="wf-card' + (f.topRank ? ' wf-card--top' : '') + '" style="animation-delay:' + (Math.min(i, 12) * 0.04) + 's">' +
            cardImage(f) +
            '<div class="wf-card-body">' +
            '<div class="wf-card-head">' +
            '<div class="wf-card-tags">' +
            '<span class="wf-type wf-type--' + f.type + '">' + typeLabel(f.type) + '</span>' +
            rankBadge(f) +
            '</div>' +
            '<span class="wf-region" title="' + escapeAttr(f.province) + '">' + f.province + '</span>' +
            '</div>' +
            '<h3 class="wf-card-name" title="' + escapeAttr(name) + '">' + name + '</h3>' +
            '<p class="wf-card-desc">' + f.description + '</p>' +
            '<div class="wf-meta">' +
            heightMeta(f) +
            '<div><span class="wf-meta-label">' + tr('water.season', 'فصل') + '</span><span class="wf-meta-value">' + f.season + '</span></div>' +
            '<div><span class="wf-meta-label">' + tr('water.category', 'دسته') + '</span><span class="wf-meta-value">' + f.category + '</span></div>' +
            '</div>' +
            peakLinks(f) +
            mapButton(f, name) +
            '</div></article>';
    }

    function activeType() {
        var tab = document.querySelector('#waterTypeTabs .wf-tab.active');
        return tab ? tab.getAttribute('data-type') : 'all';
    }

    function activeProvince() {
        var tab = document.querySelector('#waterProvinceTabs .wf-tab.active');
        return tab ? tab.getAttribute('data-province') : 'all';
    }

    function filterFeatures() {
        var type = activeType();
        var province = activeProvince();
        var q = (document.getElementById('waterSearch') || {}).value || '';
        q = q.trim().toLowerCase();
        return allFeatures.filter(function (f) {
            if (type !== 'all' && f.type !== type) return false;
            if (province !== 'all' && f.province !== province) return false;
            if (!q) return true;
            var hay = [f.name, f.nameEn || '', f.province, f.description, f.category].join(' ').toLowerCase();
            return hay.indexOf(q) !== -1;
        });
    }

    function renderGrid() {
        var grid = document.getElementById('waterGrid');
        var countEl = document.getElementById('waterCount');
        if (!grid) return;

        var list = filterFeatures();
        if (!list.length) {
            grid.innerHTML = '<p class="wf-loading">' + tr('water.empty', 'موردی یافت نشد.') + '</p>';
        } else {
            grid.innerHTML = list.map(function (f, i) { return buildCard(f, i); }).join('');
        }
        if (countEl) {
            countEl.textContent = tr('water.featureCount', '{n} مورد').replace('{n}',
                window.I18n && I18n.isEn() ? String(list.length) : list.length.toLocaleString('fa-IR'));
        }
    }

    function buildTabs(containerId, attr, items, activeFn, labelFn) {
        var tabs = document.getElementById(containerId);
        if (!tabs) return;
        var current = activeFn();
        tabs.innerHTML = items.map(function (item) {
            var label = labelFn(item);
            var active = item === current ? ' active' : '';
            return '<button type="button" class="wf-tab' + active + '" data-' + attr + '="' + item + '" title="' + escapeAttr(label) + '">' + label + '</button>';
        }).join('');

        tabs.querySelectorAll('.wf-tab').forEach(function (btn) {
            btn.addEventListener('click', function () {
                tabs.querySelectorAll('.wf-tab').forEach(function (t) { t.classList.remove('active'); });
                btn.classList.add('active');
                renderGrid();
            });
        });
    }

    function renderAll(features) {
        allFeatures = features;
        buildTabs('waterTypeTabs', 'type', ['all', 'waterfall', 'river'], activeType, function (t) {
            if (t === 'all') return tr('water.all', 'همه');
            if (t === 'waterfall') return tr('water.waterfalls', 'آبشارها');
            return tr('water.rivers', 'رودخانه‌ها');
        });
        buildTabs('waterProvinceTabs', 'province',
            ['all'].concat(Array.from(new Set(features.map(function (f) { return f.province; }))).sort()),
            activeProvince,
            function (p) { return p === 'all' ? tr('water.allProvinces', 'همه استان‌ها') : p; }
        );
        renderGrid();
    }

    function openWaterMap(lat, lng, name) {
        var modal = document.getElementById('wfMapModal');
        var titleEl = document.getElementById('wfMapModalTitle');
        if (!modal || typeof L === 'undefined') return;

        titleEl.textContent = name;
        modal.classList.add('open');
        document.body.style.overflow = 'hidden';

        setTimeout(function () {
            if (!modalMap) {
                modalMap = L.map('wfModalMap', { scrollWheelZoom: true }).setView([lat, lng], 12);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap'
                }).addTo(modalMap);
            } else {
                modalMap.setView([lat, lng], 12);
            }
            if (modalMarker) modalMap.removeLayer(modalMarker);
            modalMarker = L.marker([lat, lng]).addTo(modalMap);
            modalMap.invalidateSize();
        }, 120);
    }

    function closeModal() {
        var modal = document.getElementById('wfMapModal');
        if (modal) modal.classList.remove('open');
        document.body.style.overflow = '';
    }

    function bindEvents() {
        var search = document.getElementById('waterSearch');
        if (search) search.addEventListener('input', renderGrid);

        document.getElementById('waterGrid').addEventListener('click', function (e) {
            var btn = e.target.closest('.wf-map-btn');
            if (!btn) return;
            openWaterMap(parseFloat(btn.dataset.lat), parseFloat(btn.dataset.lng), btn.dataset.name);
        });

        var overlay = document.getElementById('wfMapModalOverlay');
        var closeBtn = document.getElementById('wfMapModalClose');
        if (overlay) overlay.addEventListener('click', closeModal);
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
    }

    function load() {
        if (allFeatures.length) return;
        fetch('data/water-features.json', { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                renderAll(data);
                bindEvents();
            })
            .catch(function () {
                var grid = document.getElementById('waterGrid');
                if (grid) grid.innerHTML = '<p class="wf-loading">' + tr('water.loadFail', 'بارگذاری داده ممکن نشد.') + '</p>';
            });
    }

    document.addEventListener('DOMContentLoaded', load);
    document.addEventListener('3tiq:i18nready', load);
    document.addEventListener('3tiq:languagechange', function () {
        if (allFeatures.length) renderAll(allFeatures);
    });
})();
