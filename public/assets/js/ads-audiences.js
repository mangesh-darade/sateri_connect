/* Ads > Audience manager: list actions, the editor and Meta targeting search. */
(function ($) {
    'use strict';

    var $page = $('#adsAudiencePage');
    if (!$page.length) { return; }

    var base = (APP.baseUrl || '') + '/ads';
    var canManage = $page.data('can-manage') === 1 || $page.data('can-manage') === '1';
    var restricted = ['housing', 'employment', 'credit'];
    var radii = [0, 17, 25, 30, 40, 50, 60, 80];
    var pinRadii = [1, 2, 3, 5, 8, 10, 15, 20, 25, 30, 40, 50, 60, 80];
    var kinds = JSON.parse($('#audKinds').text() || '{}');
    var lists = {};
    var searchTimer = null;

    function errorMessage(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback;
    }

    function emptyLists() {
        return { include: [], exclude: [], locales: [], interests: [], behaviors: [], exclude_interests: [], work_positions: [], work_employers: [], industries: [] };
    }

    function isRestricted() {
        return restricted.indexOf($('#audCategory').val()) !== -1;
    }

    /* ---------- Chips ---------- */

    function itemKey(listName, item) {
        return (listName === 'include' || listName === 'exclude') ? item.type + ':' + item.key : String(item.id);
    }

    function renderChips(listName) {
        var $box = $page.find('.js-aud-chips[data-list="' + listName + '"]').empty();
        if (listName === 'exclude_interests') {
            $page.find('.js-aud-excluded').toggleClass('d-none', !lists[listName].length);
        }
        lists[listName].forEach(function (item, i) {
            var $chip = $('<span class="badge bg-light text-dark border me-1 mb-1 p-2 d-inline-flex align-items-center gap-1">');
            if (listName === 'include' || listName === 'exclude') {
                $chip.append($('<span>').text((kinds[item.type] || item.type) + ': ' + item.name + (item.region && item.type !== 'region' ? ', ' + item.region : '')));
                if (listName === 'include' && item.type === 'city') {
                    var $radius = $('<select class="form-select form-select-sm py-0 js-aud-radius" style="width:auto">').attr('data-index', i);
                    radii.forEach(function (r) {
                        $radius.append($('<option>').val(r).text(r === 0 ? 'Whole city' : '+' + r + ' km').prop('selected', Number(item.radius || 0) === r));
                    });
                    $chip.append($radius);
                }
                if (listName === 'include' && item.type === 'pin') {
                    var $pinRadius = $('<select class="form-select form-select-sm py-0 js-aud-pin-radius" style="width:auto">').attr('data-index', i);
                    var choices = pinRadii.indexOf(Number(item.radius)) === -1 ? pinRadii.concat([Number(item.radius)]).sort(function (a, b) { return a - b; }) : pinRadii;
                    choices.forEach(function (r) {
                        $pinRadius.append($('<option>').val(r).text(r + ' km').prop('selected', Number(item.radius) === r));
                    });
                    $chip.append($pinRadius);
                }
            } else {
                $chip.append($('<span>').text(item.name));
            }
            if (canManage) {
                $chip.append($('<button type="button" class="btn-close btn-close-sm ms-1 js-aud-remove" aria-label="Remove">').attr('data-list', listName).attr('data-index', i));
            }
            $box.append($chip);
        });
    }

    function renderAll() {
        Object.keys(lists).forEach(renderChips);
    }

    /* ---------- Map pins (Meta custom locations) ---------- */

    var map = null;
    var pinLayer = null;
    var draft = { marker: null, circle: null };

    function minPinRadius() {
        return isRestricted() ? 25 : 1;
    }

    function drawPins() {
        if (!map) { return; }
        pinLayer.clearLayers();
        lists.include.forEach(function (item) {
            if (item.type !== 'pin') { return; }
            L.circle([item.latitude, item.longitude], { radius: item.radius * 1000, color: '#1a5f66', weight: 1, fillOpacity: 0.15 })
                .bindTooltip($('<span>').text(item.name + ' (' + item.radius + ' km)')[0])
                .addTo(pinLayer);
        });
    }

    function setDraft(lat, lng, name) {
        var radius = Number($('#audPinRadius').val()) * 1000;
        if (!draft.marker) {
            draft.marker = L.marker([lat, lng], { draggable: canManage }).addTo(map);
            draft.circle = L.circle([lat, lng], { radius: radius, color: '#f59e0b', weight: 2, fillOpacity: 0.1 }).addTo(map);
            draft.marker.on('drag', function (e) { draft.circle.setLatLng(e.target.getLatLng()); });
        } else {
            draft.marker.setLatLng([lat, lng]);
            draft.circle.setLatLng([lat, lng]);
        }
        if (name !== null) { $('#audPinName').val(name); }
        map.invalidateSize();
        map.fitBounds(L.latLng(lat, lng).toBounds(radius * 2), { maxZoom: 15, animate: false });
        $('#audPinAdd').prop('disabled', !canManage);
    }

    function clearDraft() {
        if (draft.marker) { map.removeLayer(draft.marker); map.removeLayer(draft.circle); }
        draft = { marker: null, circle: null };
        $('#audPinAdd').prop('disabled', true);
    }

    function initMap() {
        if (typeof L === 'undefined') {
            $('#audPinMap').addClass('d-flex align-items-center justify-content-center small text-muted').text('The map could not be loaded. Check the internet connection and reload the page.');
            return;
        }
        if (map) { map.invalidateSize(); return; }
        map = L.map('audPinMap').setView([20.59, 78.96], 5);
        // Esri street tiles need no key and allow local use; the OSM tile server blocks such apps (403).
        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 19,
            attribution: 'Tiles &copy; <a href="https://www.esri.com">Esri</a>'
        }).addTo(map);
        pinLayer = L.layerGroup().addTo(map);
        // The editor has just been shown; measure again once the page layout has settled.
        window.setTimeout(function () { map.invalidateSize(); }, 300);
        map.on('click', function (e) {
            if (canManage) { setDraft(e.latlng.lat, e.latlng.lng, null); }
        });
    }

    function showPinRadius() {
        var $range = $('#audPinRadius');
        $range.attr('min', minPinRadius());
        if (Number($range.val()) < minPinRadius()) { $range.val(minPinRadius()); }
        $('#audPinRadiusText').text($range.val() + ' km');
        if (draft.circle) {
            draft.circle.setRadius(Number($range.val()) * 1000);
            map.fitBounds(draft.circle.getLatLng().toBounds(Number($range.val()) * 2000), { maxZoom: 15, animate: false });
        }
    }

    $('#audPinRadius').on('input change', showPinRadius);

    function findPlace() {
        var q = $.trim($('#audPinQuery').val());
        var $results = $('#audPinResults');
        if (q.length < 3) { APP.toast('Type at least 3 letters of the place.', 'warning'); return; }
        var country = $.trim($('#audCountry').val()).toLowerCase();
        var data = { format: 'jsonv2', q: q, limit: 6, countrycodes: /^[a-z]{2}$/.test(country) ? country : '' };
        var box = joinBoxes(placeParents());
        if (box) { data.viewbox = box.join(','); data.bounded = 1; }
        $.ajax({
            url: 'https://nominatim.openstreetmap.org/search',
            data: data,
            dataType: 'json',
            beforeSend: function () { $('#audPinFind').prop('disabled', true); },
            complete: function () { $('#audPinFind').prop('disabled', false); },
            success: function (rows) {
                $results.empty().removeClass('d-none');
                if (!rows || !rows.length) {
                    $results.append('<div class="list-group-item small text-muted">No place found. Try a nearby landmark or click on the map.</div>');
                    return;
                }
                rows.forEach(function (row) {
                    $results.append($('<button type="button" class="list-group-item list-group-item-action small js-aud-place">')
                        .data('place', row).text(row.display_name));
                });
            },
            error: function () { APP.toast('Place search is not available right now. Click on the map instead.', 'error'); }
        });
    }

    $('#audPinFind').on('click', findPlace);

    $page.on('click', '.js-aud-place', function () {
        var place = $(this).data('place');
        $('#audPinResults').addClass('d-none').empty();
        var name = String(place.display_name || '').split(',').slice(0, 3).join(',');
        setDraft(Number(place.lat), Number(place.lon), name);
    });
    $('#audPinQuery').on('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); window.clearTimeout(placeTimer); findPlace(); }
    });

    /* ---------- State, district, tahsil and locality pickers ---------- */

    // States, districts and tahsils come from the app (ads/areas, Local Government Directory of India) and
    // only narrow the search. Each picked area is looked up once on Photon for its map box.
    // Localities are suggested as you type by the Photon API (Nominatim's policy does not allow
    // search-as-you-type); requests wait until typing pauses and answers are kept for the page visit.
    // A picked locality becomes a pin.
    var AREA_LEVELS = ['state', 'district', 'tahsil'];
    var AREA_CHILD = { state: 'district', district: 'tahsil' };
    var area = emptyArea();
    var areaOptions = { state: [], district: [], tahsil: [] };
    var areaRequest = { state: 0, district: 0, tahsil: 0 };
    var placeCache = {};
    var placeTimer = null;
    var placeXhr = null;
    var PLACE_LAYERS = ['locality', 'district', 'street', 'house', 'other', 'city'];

    function emptyArea() {
        return { state: [], district: [], tahsil: [] };
    }

    function countryCode() {
        return $.trim($('#audCountry').val()).toUpperCase();
    }

    // Photon extent is [lon, lat, lon, lat]; a box here is minLon, minLat, maxLon, maxLat.
    function extentBox(extent) {
        if (!extent || extent.length !== 4) { return null; }
        return [Math.min(extent[0], extent[2]), Math.min(extent[1], extent[3]), Math.max(extent[0], extent[2]), Math.max(extent[1], extent[3])];
    }

    function inBox(box, lon, lat) {
        return box && lon >= box[0] && lon <= box[2] && lat >= box[1] && lat <= box[3];
    }

    function joinBoxes(items) {
        var box = null;
        $.each(items, function (i, item) {
            if (!item.box) { return; }
            if (!box) { box = item.box.slice(); return; }
            box = [Math.min(box[0], item.box[0]), Math.min(box[1], item.box[1]), Math.max(box[2], item.box[2]), Math.max(box[3], item.box[3])];
        });
        return box;
    }

    function idsOf(items) {
        return $.map(items, function (item) { return item.id; });
    }

    function nameOf(level, id) {
        var found = $.grep(area[level], function (item) { return item.id === id; });
        return found.length ? found[0].name : '';
    }

    // The deepest picked level decides where localities may be.
    function placeParents() {
        if (area.tahsil.length) { return area.tahsil; }
        if (area.district.length) { return area.district; }
        return area.state;
    }

    function fitsPlace(p, lon, lat) {
        var parents = placeParents();
        // Names differ between the directory and OSM, so the check is by map box; an area not found on the map does not filter.
        var located = $.grep(parents, function (item) { return !!item.box; });
        if (!located.length) { return true; }
        var county = String(p.county || '').toLowerCase();
        return located.some(function (item) {
            // OSM calls a tahsil "Haveli Subdistrict" or "Kankavli Taluka"; the directory says "Haveli".
            return inBox(item.box, lon, lat) || (parents === area.tahsil && county !== '' && county.indexOf(item.name.toLowerCase()) === 0);
        });
    }

    function placeLabel(p) {
        var parts = [];
        $.each([p.name, p.street, p.district, p.city, p.county, p.state, p.postcode], function (i, part) {
            if (part && parts.indexOf(part) === -1) { parts.push(part); }
        });
        return parts.join(', ');
    }

    /* Area lists (state, district, tahsil) */

    function loadAreaOptions(level) {
        var parentLevel = level === 'district' ? 'state' : (level === 'tahsil' ? 'district' : null);
        var data = { country: countryCode(), level: level };
        // Only the newest answer per level is used; a slower older one would drop newly picked parents.
        var requestNo = ++areaRequest[level];
        if (parentLevel) {
            // PHP reads repeated values only as parent[]=1&parent[]=2.
            data['parent[]'] = idsOf(area[parentLevel]);
            if (!data['parent[]'].length) { areaOptions[level] = []; showAreaHint(); return; }
        }
        $.ajax({
            url: base + '/areas',
            data: data,
            traditional: true,
            dataType: 'json',
            beforeSend: function () { $('#audPinInput-' + level).prop('disabled', true); },
            complete: function () { $('#audPinInput-' + level).prop('disabled', !canPickArea(level)); },
            success: function (res) {
                if (requestNo !== areaRequest[level]) { return; }
                var payload = (res && res.data) || {};
                areaOptions[level] = payload.areas || [];
                $('#audPinAreaNote').toggleClass('d-none', payload.available !== false).text((res && res.message) || '');
                showAreaHint();
            },
            error: function (xhr) {
                if (requestNo !== areaRequest[level]) { return; }
                areaOptions[level] = [];
                APP.toast(errorMessage(xhr, 'Could not load the area list'), 'error');
            }
        });
    }

    function canPickArea(level) {
        if (level === 'district') { return area.state.length > 0; }
        if (level === 'tahsil') { return area.district.length > 0; }
        return true;
    }

    function showAreaHint() {
        $.each(AREA_LEVELS, function (i, level) {
            var $input = $('#audPinInput-' + level);
            $input.prop('disabled', !canPickArea(level));
            if (level !== 'state') {
                $input.attr('placeholder', canPickArea(level) ? 'Type to filter ' + areaOptions[level].length + ' ' + (level === 'district' ? 'districts' : 'tahsils') : (level === 'district' ? 'Pick a state first' : 'Pick a district first'));
            }
        });
    }

    function showAreaOptions(level) {
        var $list = $('#audPinList-' + level);
        var q = $.trim($('#audPinInput-' + level).val()).toLowerCase();
        var picked = idsOf(area[level]);
        var parentLevel = level === 'district' ? 'state' : (level === 'tahsil' ? 'district' : null);
        var matches = $.grep(areaOptions[level], function (item) {
            return picked.indexOf(item.id) === -1 && (q === '' || item.name.toLowerCase().indexOf(q) !== -1);
        });
        $list.empty().removeClass('d-none');
        if (!matches.length) {
            $list.append('<div class="list-group-item small text-muted">No match.</div>');
            return;
        }
        $.each(matches.slice(0, 60), function (i, item) {
            var text = item.name + (parentLevel && area[parentLevel].length > 1 ? ' (' + nameOf(parentLevel, item.parent_id) + ')' : '');
            $list.append($('<button type="button" class="list-group-item list-group-item-action small js-area-pick">')
                .data('item', item).attr('data-level', level).text(text));
        });
    }

    // Finds the area once on Photon so its box can bound the locality search and move the map.
    function locateArea(level, item) {
        var q = item.name;
        if (level === 'district') { q = item.name + ' district'; }
        if (level === 'tahsil') { q = item.name + ' ' + nameOf('district', item.parent_id); }
        var stateName = level === 'state' ? item.name : (level === 'district' ? nameOf('state', item.parent_id) : item.stateName);
        $.ajax({
            url: 'https://photon.komoot.io/api/',
            data: { q: q, limit: 5, lang: 'en', countrycode: countryCode(), layer: level === 'state' ? 'state' : 'county' },
            dataType: 'json',
            beforeSend: function () {},
            complete: function () {},
            success: function (res) {
                var features = $.grep((res && res.features) || [], function (f) {
                    var p = f.properties || {};
                    return !stateName || !p.state || String(p.state).toLowerCase() === stateName.toLowerCase() || (level === 'state' && String(p.name).toLowerCase() === stateName.toLowerCase());
                });
                if (!features.length) { return; }
                var props = features[0].properties || {};
                var c = (features[0].geometry && features[0].geometry.coordinates) || [];
                item.box = extentBox(props.extent);
                if (!item.box && c.length === 2) {
                    var half = level === 'district' ? 0.4 : 0.25;
                    item.box = [c[0] - half, c[1] - half, c[0] + half, c[1] + half];
                }
                if (c.length === 2) { item.lon = Number(c[0]); item.lat = Number(c[1]); }
                fitArea(area[level]);
                renderArea();
            },
            error: function () {}
        });
    }

    function renderArea() {
        $.each(AREA_LEVELS, function (i, level) {
            var $box = $('#audPinChips-' + level).empty();
            $.each(area[level], function (index, item) {
                var $chip = $('<span class="badge rounded-pill text-bg-light border me-1 mb-1 d-inline-flex align-items-center gap-1">').text(item.name);
                if (level !== 'state' && canManage && item.lat) {
                    $chip.append($('<button type="button" class="btn btn-link btn-sm p-0 js-area-pin" title="Pin the centre of this area">')
                        .attr('data-level', level).attr('data-index', index).text('Pin'));
                }
                $chip.append($('<button type="button" class="btn-close btn-close-sm js-area-remove" aria-label="Remove">')
                    .attr('data-level', level).attr('data-index', index));
                $box.append($chip);
            });
        });
    }

    function fitArea(items) {
        var box = joinBoxes(items);
        if (map && box) { map.fitBounds([[box[1], box[0]], [box[3], box[2]]], { animate: false }); }
    }

    // Drops picked children whose parent is no longer picked, then reloads the child lists.
    function pruneChildren(level) {
        var child = AREA_CHILD[level];
        if (!child) { return; }
        var parentIds = idsOf(area[level]);
        area[child] = $.grep(area[child], function (item) { return parentIds.indexOf(item.parent_id) !== -1; });
        loadAreaOptions(child);
        pruneChildren(child);
    }

    function resetArea() {
        area = emptyArea();
        areaOptions = { state: [], district: [], tahsil: [] };
        $('#audPinInput-state, #audPinInput-district, #audPinInput-tahsil, #audPinQuery').val('');
        $page.find('.js-place-list').addClass('d-none').empty();
        renderArea();
        loadAreaOptions('state');
        showAreaHint();
    }

    $page.on('focus input', '.js-area-input', function () {
        showAreaOptions($(this).data('level'));
    });

    $page.on('click', '.js-area-pick', function () {
        var level = $(this).data('level');
        var picked = $.extend({}, $(this).data('item'));
        if (level === 'tahsil') {
            var district = $.grep(area.district, function (d) { return d.id === picked.parent_id; })[0];
            picked.stateName = district ? nameOf('state', district.parent_id) : '';
        }
        area[level].push(picked);
        $('#audPinInput-' + level).val('');
        $('#audPinList-' + level).addClass('d-none').empty();
        renderArea();
        locateArea(level, picked);
        if (AREA_CHILD[level]) { loadAreaOptions(AREA_CHILD[level]); }
    });

    $page.on('click', '.js-area-remove', function () {
        var level = $(this).data('level');
        area[level].splice(Number($(this).data('index')), 1);
        pruneChildren(level);
        renderArea();
    });

    $page.on('click', '.js-area-pin', function () {
        var item = area[$(this).data('level')][Number($(this).data('index'))];
        if (item && map && item.lat) { setDraft(item.lat, item.lon, item.name); }
    });

    $('#audCountry').on('change', resetArea);

    /* Localities (Photon, as you type) */

    function showPlaces($list, features) {
        var seen = [];
        features = $.grep(features, function (feature) {
            var p = feature.properties || {};
            var c = (feature.geometry && feature.geometry.coordinates) || [];
            var label = placeLabel(p);
            if (c.length !== 2 || seen.indexOf(label) !== -1) { return false; }
            if (!fitsPlace(p, Number(c[0]), Number(c[1]))) { return false; }
            seen.push(label);
            return true;
        });
        $list.empty().removeClass('d-none');
        if (!features.length) {
            $list.append('<div class="list-group-item small text-muted">No match inside the areas you picked. Try another spelling or click on the map.</div>');
            return;
        }
        $.each(features, function (i, feature) {
            $list.append($('<button type="button" class="list-group-item list-group-item-action small js-place-pick">')
                .data('feature', feature).text(placeLabel(feature.properties || {})));
        });
    }

    function suggestPlaces() {
        var $list = $('#audPinResults');
        var q = $.trim($('#audPinQuery').val());
        if (q.length < 2) { $list.addClass('d-none').empty(); return; }

        var data = { q: q, limit: 15, lang: 'en', countrycode: countryCode(), layer: PLACE_LAYERS };
        var box = joinBoxes(placeParents());
        if (box) { data.bbox = box.join(','); }
        var key = $.param(data, true);
        if (placeCache[key]) { showPlaces($list, placeCache[key]); return; }

        $.ajax({
            url: 'https://photon.komoot.io/api/',
            data: data,
            traditional: true,
            dataType: 'json',
            beforeSend: function (xhr) { if (placeXhr) { placeXhr.abort(); } placeXhr = xhr; },
            complete: function (xhr) { if (placeXhr === xhr) { placeXhr = null; } },
            success: function (res) {
                placeCache[key] = (res && res.features) || [];
                showPlaces($list, placeCache[key]);
            },
            error: function (xhr, status) {
                if (status !== 'abort') { $list.addClass('d-none').empty(); }
            }
        });
    }

    $('#audPinQuery').on('input', function () {
        window.clearTimeout(placeTimer);
        placeTimer = window.setTimeout(suggestPlaces, 400);
    });

    $page.on('click', '.js-place-pick', function () {
        var feature = $(this).data('feature') || {};
        var props = feature.properties || {};
        var coords = feature.geometry.coordinates;
        $('#audPinResults').addClass('d-none').empty();
        if (!canManage) { return; }
        // Each picked locality becomes its own pin with the radius set on the slider.
        $('#audPinQuery').val('');
        addPin(Number(coords[1]), Number(coords[0]), placeLabel(props).split(', ').slice(0, 2).join(', '));
    });

    // Adds one pin to the included locations. Returns false when Meta's rules refuse it.
    function addPin(lat, lng, name) {
        var radius = Number($('#audPinRadius').val());
        if (radius < minPinRadius()) { APP.toast('Housing, employment and credit ads need a radius of at least 25 km.', 'error'); return false; }
        if (lists.include.filter(function (x) { return x.type === 'pin'; }).length >= 200) { APP.toast('Meta allows up to 200 pins.', 'error'); return false; }
        lat = Math.round(lat * 100000) / 100000;
        lng = Math.round(lng * 100000) / 100000;
        var item = { type: 'pin', key: lat.toFixed(5) + ':' + lng.toFixed(5), latitude: lat, longitude: lng, radius: radius, name: $.trim(name) || (lat.toFixed(4) + ', ' + lng.toFixed(4)) };
        if (lists.include.some(function (x) { return x.type === 'pin' && x.key === item.key; })) { APP.toast('This pin is already added.', 'warning'); return false; }
        lists.include.push(item);
        if (lists.include.some(function (x) { return x.type !== 'pin'; })) {
            APP.toast('Also selected: a country, state or city. If this pin is inside it, remove the wider location, otherwise Meta may refuse the overlap.', 'warning');
        } else {
            APP.toast('Added ' + item.name + ' (' + radius + ' km).', 'success');
        }
        renderChips('include');
        drawPins();
        return true;
    }

    $('#audPinAdd').on('click', function () {
        if (!draft.marker) { return; }
        var pos = draft.marker.getLatLng();
        if (addPin(pos.lat, pos.lng, $('#audPinName').val())) {
            clearDraft();
            $('#audPinQuery, #audPinName').val('');
        }
    });

    $page.on('click', '.js-aud-remove', function () {
        var name = $(this).data('list');
        lists[name].splice(Number($(this).data('index')), 1);
        renderChips(name);
        drawPins();
    });

    $page.on('change', '.js-aud-pin-radius', function () {
        var r = Number($(this).val());
        if (r < minPinRadius()) { APP.toast('Housing, employment and credit ads need a radius of at least 25 km.', 'error'); r = minPinRadius(); }
        lists.include[Number($(this).data('index'))].radius = r;
        renderChips('include');
        drawPins();
    });

    $page.on('change', '.js-aud-radius', function () {
        lists.include[Number($(this).data('index'))].radius = Number($(this).val());
    });

    /* ---------- Meta targeting search ---------- */

    $page.on('input', '.js-aud-search', function () {
        var $input = $(this);
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () { runSearch($input); }, 350);
    });

    $page.on('focus', '.js-aud-search[data-type="behavior"], .js-aud-search[data-type="industry"]', function () {
        if ($.trim($(this).val()) === '') { runSearch($(this)); }
    });

    function runSearch($input) {
        var type = $input.data('type');
        var q = $.trim($input.val());
        var $results = $input.siblings('.js-aud-results');
        if (type !== 'behavior' && type !== 'industry' && q.length < 2) { $results.addClass('d-none').empty(); return; }

        $.ajax({
            url: base + '/targeting/search',
            data: { type: type, q: q, country: type === 'location' ? $.trim($('#audCountry').val()) : '' },
            dataType: 'json',
            beforeSend: function () { $results.removeClass('d-none').html('<div class="list-group-item small text-muted">Searching Meta...</div>'); },
            success: function (res) { showResults($input, $results, (res && res.data) || []); },
            error: function (xhr) {
                $results.html($('<div class="list-group-item small text-danger">').text(errorMessage(xhr, 'Search failed.')));
            }
        });
    }

    function showResults($input, $results, items) {
        $results.empty();
        if (!items.length) {
            $results.append('<div class="list-group-item small text-muted">No match on Meta. Try a nearby city, the PIN code or a different spelling.</div>');
            return;
        }
        items.forEach(function (item) {
            var label = item.label || item.name;
            var $row = $('<button type="button" class="list-group-item list-group-item-action small">').data('item', item);
            if ($input.data('type') === 'location') {
                $row.append($('<span class="badge bg-secondary me-2">').text(kinds[item.type] || item.type));
            }
            $row.append($('<span>').text(label));
            if (item.path) { $row.append($('<div class="text-muted">').text(item.path)); }
            $results.append($row);
        });
    }

    $page.on('click', '.js-aud-results .list-group-item-action', function () {
        var $results = $(this).closest('.js-aud-results');
        var $input = $results.siblings('.js-aud-search');
        var listName = $input.data('target');
        var item = $.extend({}, $(this).data('item'));
        if ((listName === 'include' || listName === 'exclude') && item.type === 'zip' && isRestricted()) {
            APP.toast('PIN codes cannot be used for housing, employment or credit ads.', 'error');
            return;
        }
        if (listName === 'include' && item.type === 'city') { item.radius = 0; }
        var key = itemKey(listName, item);
        var exists = lists[listName].some(function (x) { return itemKey(listName, x) === key; });
        if (!exists) { lists[listName].push(item); }
        renderChips(listName);
        $input.val('');
        $results.addClass('d-none').empty();
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.js-aud-search, .js-aud-results, .js-aud-idea').length) {
            $page.find('.js-aud-results').addClass('d-none').empty();
        }
        if (!$(e.target).closest('.js-place-input, .js-area-input, #audPinFind, .js-place-list').length) {
            $page.find('.js-place-list').addClass('d-none').empty();
        }
    });

    /* ---------- Special ad category ---------- */

    function applyRestriction() {
        var on = isRestricted();
        $('#audRestrict').toggleClass('d-none', !on);
        if (on) {
            $('#audAgeMin').val('18');
            $('#audAgeMax').val('65');
            $('#audGender').val('all');
        }
        $('#audAgeMin, #audAgeMax, #audGender').prop('disabled', on || !canManage);
        $page.find('.js-aud-search[data-target="work_positions"], .js-aud-search[data-target="work_employers"], .js-aud-search[data-target="industries"]')
            .prop('disabled', on || !canManage || !hasToken());
    }

    function hasToken() {
        return $page.data('token') === 1 || $page.data('token') === '1';
    }

    /* ---------- Plain help: audience type and target ideas ---------- */

    function showTypeHelp() {
        $('#audTypeHelp').text($('#audType').val() === 'advantage'
            ? 'Meta treats your interests, job titles and other details as suggestions and can show the ad to more people when it expects better results. Locations still apply. Meta needs "age from" 25 or lower and "age to" 65.'
            : 'The ad is shown only to people who match what you set below.');
    }

    $('#audType').on('change', showTypeHelp);

    $page.on('click', '.js-aud-idea', function () {
        $('#audIdeaTip').text($(this).data('tip')).removeClass('d-none');
        if (!hasToken()) {
            APP.toast('Save the Meta access token in Ad settings to search Meta targeting.', 'warning');
            return;
        }
        var $input = $page.find('.js-aud-search[data-type="' + $(this).data('search') + '"]').first();
        if ($input.prop('disabled')) {
            APP.toast('Not allowed for housing, employment or credit ads.', 'warning');
            return;
        }
        $input.val($(this).data('q')).trigger('focus');
        runSearch($input);
    });

    $('#audCategory').on('change', function () { applyRestriction(); showPinRadius(); });

    /* ---------- Editor ---------- */

    function openEditor(row) {
        row = row || {};
        var spec = row.spec || {};
        lists = emptyLists();
        Object.keys(lists).forEach(function (k) { lists[k] = (spec[k] || []).slice(); });
        $('#audId').val(row.id || 0);
        $('#audName').val(row.name || '');
        $('#audType').val(row.audience_type || 'saved');
        $('#audCategory').val(row.special_category || '');
        $('#audAgeMin').val(String(spec.age_min || 18));
        $('#audAgeMax').val(String(spec.age_max || 65));
        $('#audGender').val(spec.gender || 'all');
        $('#audEditorTitle').text(row.id ? (canManage ? 'Edit audience' : 'Audience') : 'New audience');
        $page.find('#audEditor input, #audEditor select').prop('disabled', !canManage);
        if ($page.data('token') !== 1 && $page.data('token') !== '1') {
            $page.find('.js-aud-search').prop('disabled', true);
        }
        renderAll();
        applyRestriction();
        showTypeHelp();
        $('#audIdeaTip').addClass('d-none').empty();
        $('#audEditor').removeClass('d-none')[0].scrollIntoView({ behavior: 'smooth' });
        initMap();
        // A new editor starts without the state and city picked for the last audience.
        resetArea();
        $page.find('.js-place-list').addClass('d-none').empty();
        if (map) {
            clearDraft();
            showPinRadius();
            drawPins();
            var bounds = null;
            lists.include.forEach(function (item) {
                if (item.type !== 'pin') { return; }
                var b = L.latLng(item.latitude, item.longitude).toBounds(item.radius * 2000);
                bounds = bounds ? bounds.extend(b) : b;
            });
            // The editor was hidden until now, so measure the map again before zooming to the pins.
            map.invalidateSize();
            if (bounds) { map.fitBounds(bounds, { maxZoom: 14, animate: false }); }
        }
        $('#audPinQuery, #audPinName').val('');
        $('#audPinQuery, #audPinFind, #audPinRadius, #audPinName').prop('disabled', !canManage);
    }

    function closeEditor() {
        $('#audEditor').addClass('d-none');
    }

    $('#audNew').on('click', function () { openEditor(null); });
    $('#audClose, #audCancel').on('click', closeEditor);

    $page.on('click', '.js-aud-edit', function () {
        $.getJSON(base + '/audiences/' + $(this).data('id'))
            .done(function (res) { openEditor((res && res.data) || {}); })
            .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not load the audience'), 'error'); });
    });

    $('#audSave').on('click', function () {
        var $btn = $(this);
        var spec = {
            include: lists.include,
            exclude: lists.exclude,
            age_min: Number($('#audAgeMin').val()),
            age_max: Number($('#audAgeMax').val()),
            gender: $('#audGender').val(),
            locales: lists.locales,
            interests: lists.interests,
            behaviors: lists.behaviors,
            exclude_interests: lists.exclude_interests,
            work_positions: lists.work_positions,
            work_employers: lists.work_employers,
            industries: lists.industries
        };
        if ($.trim($('#audName').val()) === '') { APP.toast('Enter an audience name.', 'error'); return; }
        if (!spec.include.length) { APP.toast('Add at least one location to include.', 'error'); return; }
        if (spec.age_min > spec.age_max) { APP.toast('"Age from" cannot be above "Age to".', 'error'); return; }

        $btn.prop('disabled', true);
        APP.post(base + '/audiences/save', {
            id: $('#audId').val(),
            name: $('#audName').val(),
            audience_type: $('#audType').val(),
            special_category: $('#audCategory').val(),
            spec: JSON.stringify(spec)
        })
            .done(function (res) {
                APP.toast((res && res.message) || 'Saved', 'success');
                window.setTimeout(function () { window.location.reload(); }, 600);
            })
            .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not save the audience'), 'error'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    /* ---------- List actions ---------- */

    function postAndReload(url, data) {
        APP.post(url, data || {})
            .done(function (res) {
                APP.toast((res && res.message) || 'Done', 'success');
                window.setTimeout(function () { window.location.reload(); }, 600);
            })
            .fail(function (xhr) { APP.toast(errorMessage(xhr, 'Could not do that'), 'error'); });
    }

    $page.on('click', '.js-aud-copy', function () {
        postAndReload(base + '/audiences/' + $(this).data('id') + '/duplicate');
    });

    $page.on('click', '.js-aud-archive', function () {
        var id = $(this).data('id');
        APP.confirm({ title: 'Archive audience?', text: $(this).data('name') + ' will no longer be offered for new campaigns. Campaigns that already use it cannot launch until they pick another audience.', confirmText: 'Archive' })
            .then(function (r) { if (r.isConfirmed) { postAndReload(base + '/audiences/' + id + '/archive'); } });
    });

    $page.on('click', '.js-aud-restore', function () {
        postAndReload(base + '/audiences/' + $(this).data('id') + '/archive', { restore: '1' });
    });
})(jQuery);
