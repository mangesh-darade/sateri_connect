/* The website that embeds the form may fill its boxes, for example with the slot picked on its calendar:
   frame.contentWindow.postMessage({type: 'sf-prefill', values: {demo_slot: '...'}}, '<form origin>');
   Values are only typed into the boxes. The visitor still sends the form. */
window.addEventListener('message', function (e) {
    var data = e.data;
    if (e.source !== window.parent || !data || data.type !== 'sf-prefill' || typeof data.values !== 'object') return;
    Object.keys(data.values || {}).forEach(function (key) {
        var box = document.getElementById('f-' + key);
        if (box) box.value = String(data.values[key]).slice(0, 200);
    });
});
