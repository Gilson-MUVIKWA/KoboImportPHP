<?php
session_start();
require __DIR__ . '/src/helpers.php';
$csrf = csrf_token();
$connected = !empty($_SESSION['kobo_token']) && !empty($_SESSION['kobo_server']);
$serverSaved = $_SESSION['kobo_server'] ?? 'https://kf.kobotoolbox.org';
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>KoboImport — Import Excel vers KoboToolbox</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f4f6fa;color:#1b2940}
.hero{background:linear-gradient(120deg,#003b95,#0057d8);color:#fff;border-radius:18px;padding:24px}
.card{border:0;border-radius:16px;box-shadow:0 3px 18px #1020400c}
.step{font-weight:700;color:#0057d8}
.muted{color:#65748b}
pre{white-space:pre-wrap;overflow-wrap:anywhere;max-height:260px}
.table-sm td,.table-sm th{font-size:.85rem;vertical-align:top}
.badge-soft{background:#eef4ff;color:#0b4fb3}
.required-star{color:#c62828}
.mapping-row{border-bottom:1px solid #eef1f5;padding:10px 0}
.mapping-row:last-child{border-bottom:0}
.small-note{font-size:.82rem;color:#65748b}
</style>
</head>
<body>
<div class="container py-4">
  <div class="hero mb-4">
    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
      <div>
        <h1 class="h3 mb-1">KoboImport</h1>
        <div>Importateur Excel/CSV configurable pour projets KoboToolbox existants</div>
      </div>
      <div class="text-end small">
        <div id="connBadge" class="badge <?= $connected ? 'text-bg-success' : 'text-bg-light' ?>"><?= $connected ? 'Session Kobo active' : 'Non connecté' ?></div>
      </div>
    </div>
  </div>

  <div class="alert alert-warning small">
    <strong>Avant import réel :</strong> testez sur un projet de test, lancez une simulation, puis importez 1 ligne. Les soumissions envoyées à Kobo ne sont pas annulées automatiquement.
  </div>

  <div class="card p-4 mb-3">
    <div class="step mb-3">1. Connexion à KoboToolbox</div>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Serveur</label>
        <select id="server" class="form-select">
          <option value="https://kf.kobotoolbox.org" <?= $serverSaved==='https://kf.kobotoolbox.org'?'selected':'' ?>>Global — kf.kobotoolbox.org</option>
          <option value="https://eu.kobotoolbox.org" <?= $serverSaved==='https://eu.kobotoolbox.org'?'selected':'' ?>>Europe — eu.kobotoolbox.org</option>
        </select>
      </div>
      <div class="col-md-5">
        <label class="form-label">Token API</label>
        <input id="token" class="form-control" type="password" autocomplete="off" placeholder="Collez votre token KoboToolbox">
        <div class="small-note mt-1">Le token est conservé uniquement dans la session PHP locale et n'est jamais affiché dans les logs.</div>
      </div>
      <div class="col-md-3 d-flex align-items-end gap-2">
        <button id="connect" class="btn btn-primary w-100">Connecter</button>
        <button id="disconnect" class="btn btn-outline-secondary">Déconnexion</button>
      </div>
    </div>
    <div id="connectStatus" class="mt-3"></div>
  </div>

  <div class="card p-4 mb-3">
    <div class="step mb-3">2. Choisir le projet / formulaire</div>
    <div class="row g-2 align-items-end">
      <div class="col-md-9">
        <label class="form-label">Projet</label>
        <select id="project" class="form-select" disabled>
          <option value="">Connectez-vous d'abord</option>
        </select>
      </div>
      <div class="col-md-3">
        <button id="loadSchema" class="btn btn-outline-primary w-100" disabled>Charger les questions</button>
      </div>
    </div>
    <div id="schemaInfo" class="small mt-3"></div>
  </div>

  <div class="card p-4 mb-3">
    <div class="step mb-3">3. Charger le fichier Excel / CSV</div>
    <div class="row g-2 align-items-end">
      <div class="col-md-9">
        <label class="form-label">Fichier (.xlsx, .xls, .csv)</label>
        <input id="excel" type="file" class="form-control" accept=".xlsx,.xls,.csv">
      </div>
      <div class="col-md-3">
        <button id="preview" class="btn btn-primary w-100" disabled>Lire et prévisualiser</button>
      </div>
    </div>
    <div id="previewInfo" class="mt-3"></div>
  </div>

  <div class="card p-4 mb-3">
    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
      <div class="step mb-0">4. Mapping des colonnes</div>
      <div class="d-flex gap-2 flex-wrap">
        <button id="autoMap" class="btn btn-sm btn-outline-secondary" disabled>Réappliquer l'auto-mapping</button>
        <button id="clearMap" class="btn btn-sm btn-outline-secondary" disabled>Tout effacer</button>
      </div>
    </div>
    <div class="small-note mb-2">Les champs sont identifiés par leur nom technique Kobo. Pour les groupes, le chemin complet est utilisé. Les types complexes (répétitions, médias) sont signalés mais pas entièrement automatisés.</div>
    <div id="mapping"></div>
  </div>

  <div class="card p-4 mb-3">
    <div class="step mb-3">5. Simulation et importation</div>
    <div class="row g-2 align-items-end mb-3">
      <div class="col-md-6">
        <label class="form-label">Dossier média (optionnel, pour images/fichiers)</label>
        <input id="mediaBaseDir" type="text" class="form-control" placeholder="Ex: C:\Users\gilso\OneDrive\Desktop\local_send\Print">
        <div class="small-note mt-1">Si la colonne Excel contient seulement un nom de fichier, l'importeur le cherchera dans ce dossier. Les chemins complets Windows fonctionnent aussi.</div>
      </div>
      <div class="col-md-2">
        <label class="form-label">Ligne de départ (Excel)</label>
        <input id="startRow" type="number" class="form-control" min="2" value="2">
        <div class="small-note mt-1">2 = première ligne.</div>
      </div>
      <div class="col-md-4">
        <div class="d-flex flex-wrap gap-2 mt-md-4">
          <button id="dryRun" class="btn btn-outline-primary" disabled>Simuler (sans envoi)</button>
          <button id="testImport" class="btn btn-warning" disabled>Importer 1 ligne test</button>
          <button id="allImport" class="btn btn-success" disabled>Importer toutes les lignes</button>
        </div>
      </div>
    </div>
    <div id="result" class="mt-3"></div>
  </div>

  <footer class="text-center small muted py-3">KoboImport PHP • vérifiez toujours les soumissions dans KoboToolbox après import.</footer>
</div>

<script>
const csrf = <?= json_encode($csrf) ?>;
let questions = [];
let headers = [];
let totalRows = 0;
let lastNextStart = null;
const el = (id) => document.getElementById(id);

function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function norm(s) {
  return String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]/g,'');
}
function status(target, msg, cls='info') {
  el(target).innerHTML = `<div class="alert alert-${cls} mb-0">${msg}</div>`;
}
function setBusy(btn, busy, labelBusy='Traitement...') {
  if (!btn) return;
  if (!btn.dataset.label) btn.dataset.label = btn.textContent;
  btn.disabled = !!busy;
  btn.textContent = busy ? labelBusy : btn.dataset.label;
}

async function call(action, extra = {}, includeFile = false) {
  const fd = new FormData();
  fd.append('csrf', csrf);
  fd.append(action, '1');
  fd.append('server', el('server').value);
  const tokenVal = el('token').value.trim();
  if (tokenVal) fd.append('token', tokenVal);
  Object.entries(extra).forEach(([k, v]) => {
    if (v === undefined || v === null) return;
    fd.append(k, typeof v === 'object' ? JSON.stringify(v) : String(v));
  });
  if (includeFile) {
    const f = el('excel').files[0];
    if (f) fd.append('excel', f);
  }
  const res = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
  let data;
  try { data = await res.json(); } catch (e) { throw new Error('Réponse serveur invalide (JSON attendu).'); }
  if (!res.ok || !data.ok) throw new Error(data.error || 'Erreur inconnue');
  return data;
}

function currentMapping() {
  const m = {};
  document.querySelectorAll('.map-select').forEach(s => {
    if (s.value) m[s.dataset.kobo] = s.value;
  });
  return m;
}

function updateButtons() {
  const hasQuestions = questions.length > 0;
  const hasHeaders = headers.length > 0;
  el('preview').disabled = !el('excel').files.length;
  el('autoMap').disabled = !(hasQuestions && hasHeaders);
  el('clearMap').disabled = !(hasQuestions && hasHeaders);
  const hasMapping = Object.keys(currentMapping()).length > 0;
  el('dryRun').disabled = !(hasMapping && totalRows > 0);
  el('testImport').disabled = !(hasMapping && totalRows > 0);
  el('allImport').disabled = !(hasMapping && totalRows > 0);
}

function bestGuess(question) {
  const candidates = [question.path, question.name, question.label].map(norm);
  for (const c of candidates) {
    const found = headers.find(h => norm(h) === c);
    if (found) return found;
  }
  for (const c of candidates) {
    if (!c || c.length < 3) continue;
    const found = headers.find(h => {
      const hn = norm(h);
      return hn.includes(c) || c.includes(hn);
    });
    if (found) return found;
  }
  return '';
}

function renderMapping() {
  if (!questions.length) { el('mapping').innerHTML = '<div class="text-muted">Chargez d\'abord les questions du formulaire.</div>'; return; }
  const rows = questions.map(q => {
    const guess = bestGuess(q);
    const req = q.required ? '<span class="required-star">*</span>' : '';
    const repeat = q.in_repeat ? '<span class="badge text-bg-warning ms-1">répétition</span>' : '';
    const typeBadge = `<span class="badge badge-soft ms-1">${escapeHtml(q.type || 'text')}</span>`;
    const opts = ['<option value="">— Ignorer —</option>'].concat(headers.map(h => {
      const sel = h === guess ? ' selected' : '';
      return `<option value="${escapeHtml(h)}"${sel}>${escapeHtml(h)}</option>`;
    })).join('');
    const choicesHint = (q.choices && q.choices.length) ? `<div class="small-note">Choix: ${escapeHtml(q.choices.slice(0,6).map(c=>c.name).join(', '))}${q.choices.length>6?'…':''}</div>` : '';
    let hint = '';
    if (q.type === 'select_multiple') hint = '<div class="small-note">Choix multiple : séparez les valeurs par espace ou point-virgule.</div>';
    if (['image','audio','video','file','background-audio'].includes(q.type)) hint = '<div class="small-note">Média : mettez le chemin complet du fichier (ex: C:\\...\\photo.jpg) ou le nom du fichier si le dossier média est renseigné.</div>';
    return `<div class="mapping-row row g-2 align-items-start">
      <div class="col-md-6">
        <div><strong>${escapeHtml(q.label || q.name)}</strong>${req}${typeBadge}${repeat}</div>
        <div class="small-note">Champ Kobo : <code>${escapeHtml(q.path || q.name)}</code></div>
        ${choicesHint}${hint}
      </div>
      <div class="col-md-6">
        <select class="form-select map-select" data-kobo="${escapeHtml(q.path || q.name)}">${opts}</select>
      </div>
    </div>`;
  }).join('');
  el('mapping').innerHTML = rows;
  document.querySelectorAll('.map-select').forEach(s => s.addEventListener('change', updateButtons));
  updateButtons();
}

el('connect').onclick = async () => {
  const btn = el('connect');
  try {
    setBusy(btn, true, 'Connexion...');
    const d = await call('connect');
    const projects = d.projects || [];
    el('project').innerHTML = '<option value="">— Sélectionner un projet —</option>' + projects.map(p => {
      const label = `${p.name} (${p.uid})${p.has_deployment ? '' : ' [non déployé]'}`;
      return `<option value="${escapeHtml(p.uid)}">${escapeHtml(label)}</option>`;
    }).join('');
    el('project').disabled = false;
    el('loadSchema').disabled = false;
    el('connBadge').className = 'badge text-bg-success';
    el('connBadge').textContent = 'Session Kobo active';
    const who = d.user && d.user.username ? `Connecté en tant que <strong>${escapeHtml(d.user.username)}</strong>. ` : '';
    status('connectStatus', `${who}${projects.length} projet(s) trouvé(s).`, 'success');
  } catch (e) {
    status('connectStatus', escapeHtml(e.message), 'danger');
  } finally {
    setBusy(btn, false);
  }
};

el('disconnect').onclick = async () => {
  try { await call('disconnect'); } catch (e) {}
  questions = []; headers = []; totalRows = 0; lastNextStart = null;
  el('project').innerHTML = '<option value="">Connectez-vous d\'abord</option>';
  el('project').disabled = true;
  el('loadSchema').disabled = true;
  el('schemaInfo').innerHTML = '';
  el('previewInfo').innerHTML = '';
  el('mapping').innerHTML = '';
  el('result').innerHTML = '';
  el('connBadge').className = 'badge text-bg-light';
  el('connBadge').textContent = 'Non connecté';
  status('connectStatus', 'Session locale effacée.', 'secondary');
  updateButtons();
};

el('loadSchema').onclick = async () => {
  const btn = el('loadSchema');
  const uid = el('project').value;
  if (!uid) { status('schemaInfo', 'Sélectionnez un projet.', 'warning'); return; }
  try {
    setBusy(btn, true, 'Chargement...');
    const d = await call('schema', { uid });
    questions = d.questions || [];
    const warn = [];
    const repeatCount = questions.filter(q => q.in_repeat).length;
    const complex = questions.filter(q => ['image','audio','video','file','geopoint','geotrace','geoshape','select_multiple'].includes(q.type));
    if (repeatCount) warn.push(`${repeatCount} champ(s) dans des groupes répétitifs (support partiel).`);
    if (complex.length) warn.push(`${complex.length} champ(s) de type complexe détecté(s) (géolocalisation, choix multiple, médias...). Vérifiez le format des valeurs.`);
    const warnHtml = warn.length ? `<div class="alert alert-warning mt-2 mb-0">${escapeHtml(warn.join(' '))}</div>` : '';
    status('schemaInfo', `Formulaire : <strong>${escapeHtml(d.asset)}</strong><br>UID : <code>${escapeHtml(d.uid)}</code> • ${questions.length} champ(s) importables détecté(s).${d.version_id ? `<br>Version déployée : <code>${escapeHtml(d.version_id)}</code>` : '<br><span class="text-danger">Aucune version déployée détectée.</span>'}${warnHtml}`, 'success');
    renderMapping();
  } catch (e) {
    status('schemaInfo', escapeHtml(e.message), 'danger');
  } finally {
    setBusy(btn, false);
    updateButtons();
  }
};

el('excel').addEventListener('change', updateButtons);

el('preview').onclick = async () => {
  const btn = el('preview');
  if (!el('excel').files.length) { status('previewInfo', 'Choisissez un fichier.', 'warning'); return; }
  try {
    setBusy(btn, true, 'Lecture...');
    const d = await call('preview', {}, true);
    headers = d.headers || [];
    totalRows = d.total || 0;
    lastNextStart = null;
    const sample = d.sample || [];
    const cols = headers.slice(0, 12);
    let table = '';
    if (sample.length) {
      table = '<div class="table-responsive mt-2"><table class="table table-sm table-bordered mb-0"><thead><tr>' + cols.map(c=>`<th>${escapeHtml(c)}</th>`).join('') + '</tr></thead><tbody>' +
        sample.map(r => '<tr>' + cols.map(c => `<td>${escapeHtml(r[c] ?? '')}</td>`).join('') + '</tr>').join('') + '</tbody></table></div>';
      if (headers.length > cols.length) table += `<div class="small-note mt-1">Aperçu limité aux ${cols.length} premières colonnes.</div>`;
    }
    const trunc = d.truncated ? '<div class="text-warning">Le fichier est volumineux : seules les 5000 premières lignes utiles ont été chargées.</div>' : '';
    status('previewInfo', `<strong>${totalRows}</strong> ligne(s) de données détectée(s). ${headers.length} colonne(s). ${trunc}${table}`, 'success');
    renderMapping();
  } catch (e) {
    status('previewInfo', escapeHtml(e.message), 'danger');
  } finally {
    setBusy(btn, false);
    updateButtons();
  }
};

el('autoMap').onclick = () => { renderMapping(); };
el('clearMap').onclick = () => { document.querySelectorAll('.map-select').forEach(s => s.value = ''); updateButtons(); };

function getStartIndex() {
  const v = parseInt(el('startRow').value, 10);
  if (Number.isNaN(v) || v < 2) return 0;
  return v - 2;
}

async function doImport(mode, dryRun=false) {
  const mapping = currentMapping();
  if (!Object.keys(mapping).length) { status('result', 'Associez au moins une colonne.', 'warning'); return; }
  const uid = el('project').value;
  if (!uid) { status('result', 'Sélectionnez un projet.', 'warning'); return; }
  const start = (mode === 'resume' && lastNextStart !== null) ? lastNextStart : getStartIndex();
  const effectiveMode = mode === 'resume' ? 'all' : mode;

  if (!dryRun && effectiveMode === 'all') {
    const count = Math.max(0, totalRows - start);
    if (!confirm(`Envoyer ${count} ligne(s) au projet Kobo sélectionné ? Cette action crée des soumissions réelles.`)) return;
  }
  if (!dryRun && effectiveMode === 'test') {
    if (!confirm('Envoyer 1 ligne test au projet Kobo sélectionné ?')) return;
  }

  const btn = dryRun ? el('dryRun') : (effectiveMode === 'all' ? el('allImport') : el('testImport'));
  try {
    setBusy(btn, true, 'Traitement...');
    const d = await call('import', { uid, mapping, mode: effectiveMode, start, dry_run: dryRun ? '1' : '0', media_base_dir: el('mediaBaseDir').value.trim() });
    lastNextStart = d.next_start;

    let html = `<div><strong>${dryRun ? 'Simulation' : 'Import'}</strong> terminé.</div>`;
    html += `<div>Lignes traitées : ${d.processed} • Réussites : ${d.success} • Erreurs : ${(d.errors||[]).length}</div>`;
    if (d.version_id) html += `<div class="small-note">Version formulaire utilisée : <code>${escapeHtml(d.version_id)}</code></div>`;
    if (d.next_start !== null && d.next_start !== undefined) {
      html += `<div class="mt-2"><span class="badge text-bg-info">Reprise possible</span> Prochaine ligne de départ suggérée : <strong>${d.next_start + 2}</strong>. <button class="btn btn-sm btn-outline-primary ms-2" id="resumeBtn">Reprendre l'import</button></div>`;
    }
    if ((d.warnings||[]).length) {
      html += `<div class="alert alert-warning mt-2"><strong>Avertissements</strong><pre class="mb-0">${escapeHtml(JSON.stringify(d.warnings, null, 2))}</pre></div>`;
    }
    if ((d.preview_submissions||[]).length) {
      html += `<details class="mt-2"><summary>Aperçu des soumissions ${dryRun ? 'simulées' : ''}</summary><pre>${escapeHtml(JSON.stringify(d.preview_submissions, null, 2))}</pre></details>`;
    }
    if ((d.errors||[]).length) {
      html += `<details class="mt-2" open><summary>Erreurs (${d.errors.length})</summary><pre>${escapeHtml(JSON.stringify(d.errors, null, 2))}</pre></details>`;
    }
    status('result', html, (d.errors||[]).length ? 'warning' : 'success');
    const resumeBtn = document.getElementById('resumeBtn');
    if (resumeBtn) resumeBtn.onclick = () => doImport('resume', false);
    if (d.next_start !== null && d.next_start !== undefined) el('startRow').value = String(d.next_start + 2);
  } catch (e) {
    status('result', escapeHtml(e.message), 'danger');
  } finally {
    setBusy(btn, false);
    updateButtons();
  }
}

el('dryRun').onclick = () => doImport('test', true);
el('testImport').onclick = () => doImport('test', false);
el('allImport').onclick = () => doImport('all', false);

updateButtons();
</script>
</body>
</html>
