<?php
require __DIR__ . '/lib.php'; require_login();
page_header('Gate scanner', 'gate.php'); ?>
<div class="gate">
  <div class="card">
    <video id="cam" playsinline muted hidden></video><canvas id="snap" hidden></canvas>
    <p><button id="camBtn" type="button">Start camera</button> <button id="nfcBtn" type="button" hidden>Start NFC</button>
    <label class="inline"><input type="checkbox" id="staffChk" checked> Staff checks photo first</label></p>
    <form id="f"><label>Type or scan a student ID (USB or RFID readers type here)
      <input id="code" autocomplete="off" autofocus placeholder="STU-1001"></label><button>Record scan</button></form>
  </div>
  <div>
    <div id="verify" class="card" hidden>
      <strong id="vName"></strong>
      <div class="faces"><figure><div id="regPhoto"></div>Registered photo</figure><figure><img id="live" alt="Camera snapshot at the gate">Camera now</figure></div>
      <p><button id="ok" type="button">Approve</button> <button id="no" type="button" class="danger">Reject</button></p>
    </div>
    <div id="result" class="res" role="status" aria-live="polite">Waiting for a scan.</div>
    <ul id="recent" class="plain"></ul>
  </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jsQR/1.4.0/jsQR.min.js"></script>
<script>
const CSRF = <?= json_encode(csrf()) ?>;
const $ = id => document.getElementById(id);
const cam = $('cam'), snap = $('snap');
let stream = null, pending = null, lastCode = '', lastAt = 0;

function show(cls, text){ const r = $('result'); r.className = 'res ' + cls; r.textContent = text; }
async function call(action, code){
  try {
    const r = await fetch('api/scan.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF}, body:JSON.stringify({action, code})});
    return await r.json();
  } catch (e) { return {ok:false, error:'Cannot reach the server. Check the network.'}; }
}
async function record(code){
  const d = await call('record', code);
  if (d.ok) {
    const inn = d.event === 'in'; if (navigator.vibrate) navigator.vibrate(inn ? 120 : [80, 60, 80]);
    show(inn ? 'in' : 'out', (inn ? 'Welcome, ' : 'Goodbye, ') + d.name + '. ' + (inn ? 'Entry' : 'Exit') + ' recorded at ' + d.time + '. ' +
      (d.notifications ? 'Family notified (' + d.notifications + ').' : 'No family contact saved.'));
    const li = document.createElement('li'); li.textContent = d.time + ' – ' + d.name + ' ' + (inn ? 'entered' : 'left');
    $('recent').prepend(li);
  } else show(d.duplicate ? '' : 'err', d.error || 'Scan failed.');
}
async function fromCamera(code){
  if (!$('staffChk').checked) return record(code);
  const d = await call('lookup', code);
  if (!d.ok) return show('err', d.error);
  pending = d.code;
  $('vName').textContent = d.name + (d.grade ? ' – ' + d.grade : '') + ' (' + d.code + ')';
  $('regPhoto').innerHTML = '';
  if (d.photo) { const i = document.createElement('img'); i.src = d.photo; i.alt = 'Registered photo of ' + d.name; $('regPhoto').appendChild(i); }
  else { const s = document.createElement('div'); s.className = 'av big'; s.textContent = d.name.split(' ').map(w => w[0]).join(''); $('regPhoto').appendChild(s); }
  $('live').src = snap.toDataURL('image/jpeg', 0.8);
  $('verify').hidden = false; show('', 'Compare the two photos, then approve or reject.');
}
$('ok').onclick = () => { if (!pending) return; const c = pending; pending = null; $('verify').hidden = true; record(c); };
$('no').onclick = () => { pending = null; $('verify').hidden = true; show('err', 'Rejected by staff. Nothing was recorded.'); };
$('f').onsubmit = e => { e.preventDefault(); const v = $('code').value.trim(); $('code').value = ''; if (v) record(v); $('code').focus(); };
$('camBtn').onclick = async () => {
  if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; cam.hidden = true; $('camBtn').textContent = 'Start camera'; return; }
  if (!navigator.mediaDevices) return show('err', 'The camera needs HTTPS (or localhost). Use the ID box instead.');
  try {
    stream = await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'}});
    cam.srcObject = stream; cam.hidden = false; await cam.play();
    try { if (navigator.wakeLock) await navigator.wakeLock.request('screen'); } catch (e) {} $('camBtn').textContent = 'Stop camera';
    show('', 'Camera on. Hold a QR code in front of it.'); requestAnimationFrame(tick);
  } catch (e) { show('err', 'Camera blocked. Allow camera access in the browser, or use the ID box.'); }
};
const nativeNfc = !!(window.AndroidNfc && AndroidNfc.available());
if (nativeNfc || 'NDEFReader' in window) $('nfcBtn').hidden = false;
let nfcOn = false;
window.onNativeNfc = code => { if (code) record(String(code).trim().toUpperCase()); };
$('nfcBtn').onclick = async () => {
  if (nativeNfc) {
    if (nfcOn) { AndroidNfc.stop(); nfcOn = false; $('nfcBtn').textContent = 'Start NFC'; return show('', 'NFC stopped.'); }
    if (!AndroidNfc.enabled()) return show('err', 'NFC is turned off. Turn it on in Android settings, then try again.');
    AndroidNfc.start(); nfcOn = true; $('nfcBtn').textContent = 'Stop NFC';
    return show('', 'NFC on. Tap a student card on the back of the phone.');
  }
  try {
    const reader = new NDEFReader(); await reader.scan();
    show('', 'NFC on. Tap a student card on the back of the phone.');
    reader.onreading = ev => {
      let code = '';
      for (const rec of ev.message.records) if (rec.recordType === 'text') { code = new TextDecoder(rec.encoding || 'utf-8').decode(rec.data).trim(); break; }
      if (!code) code = ev.serialNumber.replace(/:/g, '').toUpperCase();
      record(code.toUpperCase());
    };
  } catch (e) { show('err', 'NFC is off or blocked. Turn on NFC in Android settings and allow it for this site.'); }
};
function tick(){
  if (!stream) return;
  if (!pending && cam.readyState === 4 && cam.videoWidth && window.jsQR) {
    snap.width = cam.videoWidth; snap.height = cam.videoHeight;
    const c = snap.getContext('2d', {willReadFrequently:true}); c.drawImage(cam, 0, 0);
    const d = c.getImageData(0, 0, snap.width, snap.height), q = jsQR(d.data, d.width, d.height);
    if (q && q.data) { const now = Date.now(); if (q.data !== lastCode || now - lastAt > 5000) { lastCode = q.data; lastAt = now; fromCamera(q.data); } }
  }
  requestAnimationFrame(tick);
}
</script>
<?php page_footer();
