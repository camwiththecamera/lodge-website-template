// Renders the District 3 Events blocks from assets/district3-events.json —
// a generated snapshot of the Grand Lodge of Florida public calendar
// (see scripts/refresh-district-events.py). This lodge's site carries its own
// District 3 calendar natively: visitors are not sent to the Grand Lodge
// app, which is credited as the data source in text only (the credit
// line's date is updated from the data file's pull_date when this loader
// runs; the static fallback text in each page carries the shipped pull
// date). If the data file cannot be loaded, the static fallback text in
// the page remains visible.
//
// Containers (either or both may be present on a page):
//   #district3-events          full list (district-lodges.html)
//   #district3-events-compact  first N upcoming events (events.html);
//                              N from its data-limit attribute (default 8)
// Only UPCOMING events render: anything dated before today is filtered
// out at render time. Order is chronological. Events are grouped under
// one compact date heading per day; each row shows the time, event name,
// lodge, and type label, verbatim from the data file.
// No location is shown (the data file carries none).
//
// Per-event downloads: each event in both lists also gets an
// "Add to calendar" link that builds a single-event .ics from the same
// JSON data, right here in the browser, and downloads it — nothing
// leaves our own site. The UID is built with the identical slug rule
// the refresh script uses, so a downloaded event and the subscription
// feed's copy of it share a UID. Times are converted to UTC for the
// download (the feed's file uses TZID instead); the download carries
// no LOCATION, because the JSON data file has none. The whole-calendar
// subscription file is district3-events.ics at the site root, written
// by the refresh script (see the subscribe button on the pages).
(function(){
  var fullBox = document.getElementById('district3-events');
  var compactBox = document.getElementById('district3-events-compact');
  if(!fullBox && !compactBox) return;
  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var rootUrl = scriptSrc.replace(/assets\/district-events\.js(?:[?#].*)?$/, '') || new URL('./', document.baseURI).href;
  var currentEvents = [];
  function esc(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
    });
  }
  function fmtDate(iso){
    var p = String(iso || '').split('-');
    if(p.length !== 3) return esc(iso);
    var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    return d.toLocaleDateString('en-US', {weekday:'long', month:'long', day:'numeric', year:'numeric'});
  }
  function fmtPullDate(iso){
    var p = String(iso || '').split('-');
    if(p.length !== 3) return '';
    var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    return d.toLocaleDateString('en-US', {month:'long', day:'numeric', year:'numeric'});
  }
  function todayIso(){
    var n = new Date();
    function pad(x){ return (x < 10 ? '0' : '') + x; }
    return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
  }
  function fmtDateShort(iso){
    var p = String(iso || '').split('-');
    if(p.length !== 3) return esc(iso);
    var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    return d.toLocaleDateString('en-US', {weekday:'short', month:'short', day:'numeric', year:'numeric'});
  }
  function renderList(events, limit, withAdd){
    var list = limit > 0 ? events.slice(0, limit) : events;
    if(!list.length) return '<p>No upcoming District 3 events are listed right now.</p>';
    var html = '', lastDate = null;
    list.forEach(function(e, idx){
      if(e.date !== lastDate){
        if(lastDate !== null) html += '</div>';
        html += '<div class="d3-group"><h3 class="d3-date">' + esc(fmtDateShort(e.date)) + '</h3>';
        lastDate = e.date;
      }
      var name = e.title || e.type_label || 'Event';
      var type = (e.type_label && e.type_label !== name) ? ' <span class="d3-type">(' + esc(e.type_label) + ')</span>' : '';
      var when = e.time_local ? esc(e.time_local) + (e.timezone ? ' <span class="d3-tz">' + esc(e.timezone) + '</span>' : '') : '';
      html += '<div class="d3-row"><span class="d3-time">' + when + '</span>' +
        '<span class="d3-what">' + esc(name) + type + ' &mdash; ' + esc(e.lodge || '') + '</span>' +
        (withAdd ? '<a href="#" class="d3-add district3-add" data-add="' + idx + '">+ Cal</a>' : '') +
        '</div>';
    });
    if(lastDate !== null) html += '</div>';
    return html;
  }

  // ---- single-event .ics generation (mirrors the refresh script) ----
  var TZ_MAP = {
    CT: 'America/Chicago', CST: 'America/Chicago', CDT: 'America/Chicago',
    ET: 'America/New_York', EST: 'America/New_York', EDT: 'America/New_York',
    MT: 'America/Denver', MST: 'America/Denver', MDT: 'America/Denver',
    PT: 'America/Los_Angeles', PST: 'America/Los_Angeles', PDT: 'America/Los_Angeles'
  };
  function pad2(n){ return (n < 10 ? '0' : '') + n; }
  function slug(text){
    return String(text == null ? '' : text).toLowerCase()
      .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'event';
  }
  function parseTime(text){
    var m = /^(\d{1,2}):(\d{2})\s*([AaPp])[Mm]$/.exec(String(text || '').trim());
    if(!m) return null;
    var hour = parseInt(m[1], 10) % 12;
    if(m[3].toUpperCase() === 'P') hour += 12;
    return [hour, parseInt(m[2], 10)];
  }
  function eventUid(e, parsed){
    var who = e.lodge_number ? String(e.lodge_number) : 'district';
    var when = parsed ? pad2(parsed[0]) + pad2(parsed[1]) : 'allday';
    return 'd3-' + who + '-' + String(e.date || '').replace(/-/g, '') + '-' + when +
      '-' + slug(e.title || e.type_label) + '-' + slug(e.lodge) + '@example.com';
  }
  function icsEscape(s){
    return String(s).replace(/\\/g, '\\\\').replace(/;/g, '\\;')
      .replace(/,/g, '\\,').replace(/\r\n|\r|\n/g, '\\n');
  }
  function icsFold(line){
    var enc = new TextEncoder();
    var out = [], buf = '', len = 0;
    for(var i = 0; i < line.length; i++){
      var ch = line[i];
      if(/[\uD800-\uDBFF]/.test(ch) && i + 1 < line.length) ch += line[++i];
      var n = enc.encode(ch).length;
      if(len + n > 75){ out.push(buf); buf = ' ' + ch; len = 1 + n; }
      else { buf += ch; len += n; }
    }
    out.push(buf);
    return out;
  }
  function fmtUtc(dt){
    return dt.getUTCFullYear() + pad2(dt.getUTCMonth() + 1) + pad2(dt.getUTCDate()) +
      'T' + pad2(dt.getUTCHours()) + pad2(dt.getUTCMinutes()) + pad2(dt.getUTCSeconds()) + 'Z';
  }
  // The UTC instant for a wall-clock time in an IANA zone (Intl-based).
  function zonedTimeToUtc(y, mo, d, h, mi, tz){
    var dtf = new Intl.DateTimeFormat('en-US', {timeZone: tz, hourCycle: 'h23',
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit'});
    function wallAsUtc(ms){
      var o = {};
      dtf.formatToParts(new Date(ms)).forEach(function(p){ o[p.type] = p.value; });
      return Date.UTC(Number(o.year), Number(o.month) - 1, Number(o.day),
        Number(o.hour) % 24, Number(o.minute), Number(o.second));
    }
    var guess = Date.UTC(y, mo - 1, d, h, mi, 0);
    var utc = guess - (wallAsUtc(guess) - guess);
    utc = guess - (wallAsUtc(utc) - utc);
    return new Date(utc);
  }
  function buildEventIcs(e){
    var title = e.title || e.type_label || 'Event';
    var parsed = parseTime(e.time_local);
    var p = String(e.date || '').split('-');
    var y = Number(p[0]), mo = Number(p[1]), d = Number(p[2]);
    var lines = [
      'BEGIN:VCALENDAR',
      'VERSION:2.0',
      'PRODID:-//Your Lodge Name//District 3 Events//EN',
      'CALSCALE:GREGORIAN',
      'METHOD:PUBLISH',
      'BEGIN:VEVENT',
      'UID:' + eventUid(e, parsed),
      'DTSTAMP:' + fmtUtc(new Date())
    ];
    if(!parsed){
      var nd = new Date(Date.UTC(y, mo - 1, d + 1));
      lines.push('DTSTART;VALUE=DATE:' + y + pad2(mo) + pad2(d));
      lines.push('DTEND;VALUE=DATE:' + nd.getUTCFullYear() +
        pad2(nd.getUTCMonth() + 1) + pad2(nd.getUTCDate()));
    } else {
      var tz = TZ_MAP[String(e.timezone || '').toUpperCase()];
      if(tz){
        var start = zonedTimeToUtc(y, mo, d, parsed[0], parsed[1], tz);
        var end = new Date(start.getTime() + 2 * 60 * 60 * 1000);
        lines.push('DTSTART:' + fmtUtc(start));
        lines.push('DTEND:' + fmtUtc(end));
      } else {
        var e2 = new Date(Date.UTC(y, mo - 1, d, parsed[0] + 2, parsed[1]));
        lines.push('DTSTART:' + y + pad2(mo) + pad2(d) + 'T' +
          pad2(parsed[0]) + pad2(parsed[1]) + '00');
        lines.push('DTEND:' + e2.getUTCFullYear() + pad2(e2.getUTCMonth() + 1) +
          pad2(e2.getUTCDate()) + 'T' + pad2(e2.getUTCHours()) +
          pad2(e2.getUTCMinutes()) + '00');
      }
    }
    lines.push('SUMMARY:' + icsEscape(title + ' — ' + (e.lodge || '')));
    var desc = [];
    if(e.type_label && e.type_label !== title) desc.push(e.type_label);
    desc.push('District Masonic event. Full district list: ' +
      'https://www.example.com/district-lodges.html');
    lines.push('DESCRIPTION:' + icsEscape(desc.join('\n')));
    lines.push('END:VEVENT');
    lines.push('END:VCALENDAR');
    var folded = [];
    lines.forEach(function(l){ folded = folded.concat(icsFold(l)); });
    return folded.join('\r\n') + '\r\n';
  }
  function onAddClick(ev){
    var t = ev.target;
    var a = (t && t.closest) ? t.closest('a.district3-add') : null;
    if(!a) return;
    ev.preventDefault();
    var e = currentEvents[parseInt(a.getAttribute('data-add'), 10)];
    if(!e) return;
    var blob = new Blob([buildEventIcs(e)], {type: 'text/calendar;charset=utf-8'});
    var url = URL.createObjectURL(blob);
    var dl = document.createElement('a');
    dl.href = url;
    dl.download = 'district3-' + String(e.date || '') + '-' +
      slug(e.title || e.type_label) + '.ics';
    document.body.appendChild(dl);
    dl.click();
    setTimeout(function(){ URL.revokeObjectURL(url); dl.remove(); }, 1000);
  }
  if(fullBox) fullBox.addEventListener('click', onAddClick);
  if(compactBox) compactBox.addEventListener('click', onAddClick);

  fetch(new URL('assets/district3-events.json', rootUrl))
    .then(function(r){ if(!r.ok) throw new Error('bad response'); return r.json(); })
    .then(function(data){
      var pullDate = fmtPullDate(data && (data.pull_date || data.generated));
      if(pullDate){
        document.querySelectorAll('.district3-credit-date').forEach(function(el){
          el.textContent = pullDate;
        });
      }
      var today = todayIso();
      var events = ((data && data.events) || []).filter(function(e){
        return e && e.date && String(e.date) >= today;
      });
      events.sort(function(a, b){
        var ka = String(a.date) + ' ' + String(a.time_local || '');
        var kb = String(b.date) + ' ' + String(b.time_local || '');
        return ka < kb ? -1 : (ka > kb ? 1 : 0);
      });
      currentEvents = events;
      if(fullBox) fullBox.innerHTML = renderList(events, 0, true);
      if(compactBox){
        var limit = parseInt(compactBox.getAttribute('data-limit'), 10);
        compactBox.innerHTML = renderList(events, isNaN(limit) ? 8 : limit, true);
      }
    })
    .catch(function(){ /* static fallback text in the page remains visible */ });
})();
