/* Public smart form: pick a date on the calendar, then a time slot. The server checks the choice again. */
(function () {
    var box = document.getElementById('sfSlot');
    if (!box) return;
    var dates = JSON.parse(box.getAttribute('data-dates'));
    var times = JSON.parse(box.getAttribute('data-times'));
    var zone = box.getAttribute('data-zone');
    var zoneSelect = document.getElementById('sfSlotZone');
    var input = document.getElementById('sfSlotValue');
    var picked = document.getElementById('sfSlotPicked');
    var keys = Object.keys(dates);
    var taken = JSON.parse(box.getAttribute('data-taken') || '[]');
    if (!keys.length || !times.length) return;

    function isFree(day, key) {
        return taken.indexOf(day + ' ' + key) === -1;
    }

    function hasFree(day) {
        return times.some(function (t) { return isFree(day, t.key); });
    }

    var parts = input.value.split(' ');
    var date = dates[parts[0]] !== undefined && hasFree(parts[0]) ? parts[0] : (keys.filter(hasFree)[0] || keys[0]);
    var time = times.some(function (t) { return t.key === parts[1]; }) ? parts[1] : times[0].key;
    var month = date.slice(0, 7);

    function longDate(day) {
        return new Date(day + 'T12:00:00Z').toLocaleDateString('en-US', {timeZone: 'UTC', month: 'long', day: 'numeric', year: 'numeric'});
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    // A slot written in the chosen timezone. The date is added when it falls on another day.
    function shown(slot) {
        var other = zoneSelect.value;
        if (other === zone) return slot.value;
        var hm = slot.key.split(':');
        var at = new Date(Date.parse(date + 'T00:00:00Z') + (Number(hm[0]) * 60 + Number(hm[1]) - dates[date]) * 60000);
        var text = at.toLocaleTimeString('en-US', {timeZone: other, hour: '2-digit', minute: '2-digit'});
        var day = at.toLocaleDateString('en-CA', {timeZone: other});
        if (day !== date) text = at.toLocaleDateString('en-US', {timeZone: other, month: 'short', day: 'numeric'}) + ', ' + text;
        return text;
    }

    function button(text, on, className) {
        var el = document.createElement('button');
        el.type = 'button';
        el.textContent = text;
        el.className = className + (on ? ' active' : '');
        el.setAttribute('aria-pressed', on ? 'true' : 'false');
        return el;
    }

    function draw() {
        // A booked time is never the selected one; empty when the whole day is booked.
        if (!time || !isFree(date, time)) {
            var free = times.filter(function (t) { return isFree(date, t.key); })[0];
            time = free ? free.key : '';
        }
        var year = Number(month.slice(0, 4));
        var number = Number(month.slice(5, 7));
        var grid = document.getElementById('sfDays');
        var first = (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7;
        var last = new Date(Date.UTC(year, number, 0)).getUTCDate();
        var i;
        grid.textContent = '';
        ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].forEach(function (name) {
            var head = document.createElement('small');
            head.textContent = name;
            grid.appendChild(head);
        });
        for (i = 0; i < first; i++) grid.appendChild(document.createElement('span'));
        for (i = 1; i <= last; i++) {
            (function (day, label) {
                var el = button(label, day === date, 'sf-day');
                el.disabled = dates[day] === undefined || !hasFree(day);
                el.addEventListener('click', function () {
                    date = day;
                    draw();
                });
                grid.appendChild(el);
            })(month + '-' + pad(i), i);
        }
        document.getElementById('sfMonth').textContent = new Date(Date.UTC(year, number - 1, 1)).toLocaleDateString('en-US', {timeZone: 'UTC', month: 'long', year: 'numeric'});
        document.getElementById('sfPrevMonth').disabled = month <= keys[0].slice(0, 7);
        document.getElementById('sfNextMonth').disabled = month >= keys[keys.length - 1].slice(0, 7);

        var list = document.getElementById('sfTimes');
        var current = '';
        list.textContent = '';
        times.forEach(function (slot) {
            var el = button(shown(slot), slot.key === time, 'sf-time');
            el.disabled = !isFree(date, slot.key);
            el.addEventListener('click', function () {
                time = slot.key;
                draw();
            });
            list.appendChild(el);
            if (slot.key === time) current = shown(slot);
        });
        document.getElementById('sfSlotTitle').textContent = 'Available slots for ' + longDate(date) + ':';
        input.value = time ? date + ' ' + time : '';
        if (!time) {
            picked.classList.add('d-none');
            return;
        }
        picked.textContent = longDate(date) + ' at ' + current + ' (' + (zoneSelect.value === zone ? box.getAttribute('data-abbr') : zoneSelect.value.replace('_', ' ')) + ')';
        picked.classList.remove('d-none');
    }

    function move(step) {
        var at = new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5, 7)) - 1 + step, 1));
        month = at.getUTCFullYear() + '-' + pad(at.getUTCMonth() + 1);
        draw();
    }

    document.getElementById('sfPrevMonth').addEventListener('click', function () { move(-1); });
    document.getElementById('sfNextMonth').addEventListener('click', function () { move(1); });
    zoneSelect.addEventListener('change', draw);
    draw();
})();
