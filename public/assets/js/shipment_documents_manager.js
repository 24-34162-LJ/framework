/*
 * FILE PURPOSE
 * File   : public/assets/js/shipment_documents_manager.js
 * Feature: Documents
 * Purpose: Shipment documents popup: add, list and delete files.
 */

(() => {
  const dialog = document.getElementById('documentsDialog');
  if (!dialog) return;
  const form = document.getElementById('documentsUploadForm');
  const input = document.getElementById('documentFiles');
  const queue = document.getElementById('documentQueue');
  const submit = document.getElementById('documentUploadSubmit');
  const message = document.getElementById('documentUploadMessage');
  const progress = document.getElementById('documentUploadProgress');
  const dropzone = document.getElementById('documentDropzone');
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const catalog = [
    ['B/L or AWB', 'B/L or AWB'], [t('Commercial Invoice'), 'Commercial Invoice'],
    [t('Packing List'), 'Packing List'], [t('Import Entry'), 'Import Entry'],
    [t('Assessment Notice'), 'Assessment Notice'], [t('Duties Receipt'), 'Duties Receipt'],
    [t('Permit (if needed)'), 'Permit (if needed)'], [t('Other document'), 'Other Document']
  ];
  let files = [];
  let busy = false;

  const bytes = (size) => size >= 1048576 ? `${(size / 1048576).toFixed(1).replace(/\.0$/, '')} MB` : t(":p0 KB", {p0: Math.max(1, Math.round(size / 1024))});
  const esc = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));

  function render() {
    queue.replaceChildren();
    if (!files.length) {
      const empty = document.createElement('p');
      empty.className = 'document-queue-empty';
      empty.textContent = t('No files selected.');
      queue.append(empty);
    }
    files.forEach((item, index) => {
      const row = document.createElement('div');
      row.className = `document-queue-row${item.error ? ' has-error' : ''}`;
      const options = catalog.map(([label, value]) => `<option value="${esc(value)}"${item.type === value ? ' selected' : ''}>${esc(label)}</option>`).join('');
      row.innerHTML = `<div class="document-queue-file"><strong>${esc(item.file.name)}</strong><small>${bytes(item.file.size)}</small></div><label>Document type<select data-type="${index}">${options}</select></label><label>${item.type === 'Other Document' ? t('Document name') : 'Remarks <span>(optional)</span>'}<input type="text" maxlength="255" data-remarks="${index}" value="${esc(item.remarks)}" placeholder="${item.type === 'Other Document' ? 'Name of this document' : 'Add a note'}"></label><button type="button" data-remove="${index}" aria-label="Remove ${esc(item.file.name)}" ${busy ? 'disabled' : ''}>Remove</button>${item.error ? `<p class="document-row-error">${esc(item.error)}</p>` : ''}`;
      if (item.reading) row.insertAdjacentHTML('beforeend', '<p class="document-split-note">Reading this PDF to find the documents inside…</p>');
      if (item.note) row.insertAdjacentHTML('beforeend', `<p class="document-split-note">${esc(item.note)}</p>`);
      if (item.split) {
        row.classList.add('is-split');
        row.querySelectorAll('[data-type],[data-remarks]').forEach((control) => control.closest('label').remove());
        row.append(splitTable(item));
      }
      queue.append(row);
    });
    submit.disabled = busy || files.length === 0 || files.some((item) => item.error || item.reading);
  }

  /* Documents found inside one PDF. Rows set to t("Do not separate") stay only in the complete PDF. */
  function splitTable(item) {
    const box = document.createElement('div');
    box.className = 'document-split';
    item.split.forEach((part, at) => {
      const line = document.createElement('div');
      line.className = 'document-split-row';
      const options = [[t('Do not separate'), ''], ...catalog].map(([label, value]) => `<option value="${esc(value)}"${part.type === value ? ' selected' : ''}>${esc(label)}</option>`).join('');
      line.innerHTML = `<select data-part="type" aria-label="Document type">${options}</select><input data-part="title" maxlength="80" aria-label="Document name" value="${esc(part.title)}"><input data-part="first_page" type="number" min="1" aria-label="First page" value="${esc(part.first_page)}"><span>to</span><input data-part="last_page" type="number" min="1" aria-label="Last page" value="${esc(part.last_page)}"><button type="button" aria-label="Remove row">&times;</button>`;
      line.addEventListener('input', (event) => { part[event.target.dataset.part] = event.target.value; if (item.error) { item.error = ''; submit.disabled = busy || files.some((other) => other.error || other.reading); } });
      line.querySelector('button').addEventListener('click', () => { if (busy) return; item.split.splice(at, 1); if (!item.split.length) item.split = null; render(); });
      box.append(line);
    });
    const foot = document.createElement('div');
    foot.className = 'document-split-foot';
    foot.innerHTML = '<button type="button">+ Add row</button><button type="button">Keep as one file</button>';
    foot.children[0].addEventListener('click', () => { if (busy) return; item.split.push({ type: t('Other Document'), title: '', first_page: '', last_page: '' }); render(); });
    foot.children[1].addEventListener('click', () => { if (busy) return; item.split = null; item.error = ''; render(); });
    box.append(foot);
    return box;
  }

  async function readDocuments(item) {
    item.reading = true;
    render();
    try {
      const data = new FormData();
      data.append('file', item.file);
      const response = await fetch(dialog.dataset.extractEndpoint, { method: 'POST', body: data, headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin' });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error);
      const found = (result.documents || []).map((part) => ({ ...part, type: part.type === 'Internal' ? '' : part.type }));
      if (found.length > 1) {
        item.split = found;
        item.note = t(":p0 documents found. Confirm the types and pages before uploading.", {p0: found.length});
      } else if (found.length === 1 && found[0].type) {
        item.type = found[0].type;
        if (item.type === 'Other Document' && !item.remarks) item.remarks = found[0].title;
      }
    } catch (_) {
      item.note = t('The documents inside could not be read. Choose the type yourself.');
    }
    item.reading = false;
    render();
  }

  function addFiles(list) {
    for (const file of Array.from(list || [])) {
      const ext = file.name.split('.').pop().toLowerCase();
      let error = '';
      if (!['pdf', 'jpg', 'jpeg', 'png', 'xls', 'xlsx'].includes(ext)) error = t('Unsupported file type.');
      else if (!file.size || file.size > 10 * 1024 * 1024) error = t('File must be between 1 byte and 10 MB.');
      else if (files.some((item) => item.file.name === file.name && item.file.size === file.size)) error = t('This file is already in the upload list.');
      const item = { file, type: 'B/L or AWB', remarks: '', error };
      files.push(item);
      if (ext === 'pdf' && !error) readDocuments(item);
    }
    input.value = '';
    message.hidden = true;
    render();
  }

  document.querySelectorAll('[data-documents-open]').forEach((button) => button.addEventListener('click', () => {
    files = [];
    message.hidden = true;
    progress.textContent = t('Uploads are recorded in the shipment audit trail.');
    render();
    dialog.showModal();
  }));
  dialog.querySelectorAll('[data-documents-close]').forEach((button) => button.addEventListener('click', () => { if (!busy) dialog.close(); }));
  input.addEventListener('change', () => addFiles(input.files));
  dropzone.addEventListener('dragover', (event) => { event.preventDefault(); dropzone.classList.add('is-dragging'); });
  dropzone.addEventListener('dragleave', () => dropzone.classList.remove('is-dragging'));
  dropzone.addEventListener('drop', (event) => { event.preventDefault(); dropzone.classList.remove('is-dragging'); addFiles(event.dataTransfer.files); });
  queue.addEventListener('input', (event) => {
    const typeIndex = event.target.dataset.type;
    const remarksIndex = event.target.dataset.remarks;
    if (typeIndex !== undefined && files[typeIndex]) { files[typeIndex].type = event.target.value; render(); }
    if (remarksIndex !== undefined && files[remarksIndex]) files[remarksIndex].remarks = event.target.value;
  });
  queue.addEventListener('click', (event) => {
    const index = event.target.dataset.remove;
    if (index === undefined || busy) return;
    files.splice(Number(index), 1);
    render();
  });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || !files.length || files.some((item) => item.reading)) return;
    busy = true;
    render();
    message.hidden = true;
    let succeeded = 0;
    for (let index = 0; index < files.length; index += 1) {
      const item = files[index];
      progress.textContent = `Uploading ${index + 1} of ${files.length}: ${item.file.name}`;
      const data = new FormData();
      data.append('csrf', csrf);
      data.append('shipment_id', dialog.dataset.shipmentId);
      data.append('doc_type', item.type);
      data.append('remarks', item.remarks);
      data.append('file', item.file);
      const parts = (item.split || []).filter((part) => part.type);
      if (parts.length) data.append('documents', JSON.stringify(parts));
      else if (item.split) { data.set('doc_type', 'Other Document'); data.set('remarks', item.file.name.slice(0, 255)); }
      try {
        const response = await fetch(dialog.dataset.uploadEndpoint, { method: 'POST', body: data, credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.error || t('Upload failed.'));
        item.done = true;
        succeeded += 1;
      } catch (error) {
        item.error = error.message || t('Upload failed.');
      }
    }
    files = files.filter((item) => !item.done);
    busy = false;
    render();
    if (succeeded) {
      message.className = 'document-upload-message is-success';
      message.textContent = `${succeeded} document${succeeded === 1 ? '' : 's'} uploaded successfully.`;
      message.hidden = false;
      progress.textContent = files.length ? t('Fix the remaining files and retry.') : t('Refreshing shipment details…');
      if (!files.length) window.setTimeout(() => window.location.reload(), 900);
    } else {
      message.className = 'document-upload-message is-error';
      message.textContent = t('No files were uploaded. Review the messages below and try again.');
      message.hidden = false;
      progress.textContent = t('Upload did not complete.');
    }
  });

  document.querySelectorAll('[data-document-delete]').forEach((button) => button.addEventListener('click', async () => {
    if (!window.confirm(`Archive ${button.dataset.fileName || "this document"}? An admin can restore it from Archive.`)) return;
    button.disabled = true;
    const data = new FormData();
    data.append('csrf', csrf);
    data.append('document_id', button.dataset.documentDelete);
    try {
      const response = await fetch('../shipment-management/shipment_documents_delete.php', { method: 'POST', body: data, credentials: 'same-origin' });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || t('Delete failed.'));
      window.location.reload();
    } catch (error) {
      window.alert(error.message || t('The document could not be deleted.'));
      button.disabled = false;
    }
  }));
})();
