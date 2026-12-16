/*
 * FILE PURPOSE
 * File   : public/assets/js/shipment_add.js
 * Feature: Shipments
 * Purpose: Add Shipment script: manual entry, PDF reading draft, containers table.
 */

/* Shipment add: manual entry and PDF assisted draft review. */
document.addEventListener("DOMContentLoaded", () => {
    const $ = id => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf"]')?.content || "";
    const endpoint = "../shipment-management/shipment_add.php";
    const form = $("shipForm");
    const fileInput = $("pdfFile");
    const saveButton = $("saveBtn");
    const containerBody = $("containerBody");
    const names = ["bl_awb_no", "shipper_name", "consignee_name", "vessel_or_flight", "port_of_loading", "port_of_discharge", "hs_code", "incoterm", "total_packages", "total_gross_weight", "measurement_cbm", "invoice_no", "currency", "invoice_value", "freight_amount", "fob_value", "remarks"];
    let source = "manual";
    let selectedFile = null;
    let readRequest = null;
    let readFailure = false;
    let duplicateState = "clear";
    let duplicateTimer = 0;
    let extractedHsNeedsConfirmation = false;
    let saved = false;
    let requestPrefill = window.ASTRA_SHIPMENT_REQUEST || null; // client shipment request being converted

    const setText = (node, text) => { if (node) node.textContent = text || ""; };
    const setStatus = (text, error = false) => {
        const node = $("saveStatus");
        setText(node, text);
        if (node) node.classList.toggle("error", error);
    };
    async function postJson(url, data) {
        const res = await fetch(url, { method: "POST", headers: { "X-CSRF-Token": csrf }, body: data, credentials: "same-origin" });
        const text = await res.text();
        let payload;
        try { payload = JSON.parse(text); } catch (_) { throw new Error(t("The server returned an unreadable response. Please try again.")); }
        if (!res.ok) { const error = new Error(payload.error || t("Request failed.")); error.detail = payload.detail || ""; throw error; }
        return payload;
    }

    /* Mobile sidebar */
    const sidebar = $("sidebar");
    const toggle = $("menuToggle");
    if (toggle && sidebar) {
        toggle.addEventListener("click", () => { sidebar.classList.toggle("open"); document.body.classList.toggle("nav-open"); });
        document.addEventListener("click", event => { if (!sidebar.contains(event.target) && !toggle.contains(event.target)) { sidebar.classList.remove("open"); document.body.classList.remove("nav-open"); } });
    }

    function addContainerRow(values = {}) {
        const row = document.createElement("tr");
        [["container_no", t("Container No."), 20], ["seal_no", t("Seal No."), 30], ["size_type", "Size / Type", 20]].forEach(([key, label, max]) => {
            const cell = document.createElement("td");
            const input = document.createElement("input");
            input.type = "text"; input.maxLength = max; input.dataset.field = key; input.setAttribute("aria-label", label); input.placeholder = label; input.value = values[key] || "";
            input.addEventListener("input", updateChecks);
            cell.append(input); row.append(cell);
        });
        const action = document.createElement("td"); action.className = "row-action";
        const remove = document.createElement("button"); remove.type = "button"; remove.className = "btn-link-danger"; remove.textContent = t("Remove");
        remove.addEventListener("click", () => { row.remove(); updateChecks(); });
        action.append(remove); row.append(action); containerBody.append(row);
    }
    /* Documents found inside the PDF: each row becomes its own file when the shipment is saved. */
    const splitBody = $("splitBody");
    function addSplitRow(values = {}) {
        const row = document.createElement("tr");
        const put = (control, key, label) => { const cell = document.createElement("td"); control.dataset.field = key; control.setAttribute("aria-label", label); cell.append(control); row.append(cell); };
        const select = document.createElement("select");
        [["", t("Do not separate")], ...JSON.parse(splitBody.dataset.types).map(type => [type, type])].forEach(([value, text]) => select.add(new Option(text, value)));
        select.value = values.type === "Internal" ? "" : values.type || "Other Document";
        put(select, "type", t("Document type"));
        const title = document.createElement("input"); title.type = "text"; title.maxLength = 80; title.value = values.title || ""; put(title, "title", t("Document name"));
        [["first_page", t("First page")], ["last_page", t("Last page")]].forEach(([key, label]) => { const input = document.createElement("input"); input.type = "number"; input.min = "1"; input.step = "1"; input.value = values[key] || ""; put(input, key, label); });
        const action = document.createElement("td"); action.className = "row-action";
        const remove = document.createElement("button"); remove.type = "button"; remove.className = "btn-link-danger"; remove.textContent = t("Remove"); remove.addEventListener("click", () => row.remove());
        const require = () => row.querySelectorAll("[type=number]").forEach(input => input.required = !!select.value);
        select.addEventListener("change", require); require();
        action.append(remove); row.append(action); splitBody.append(row);
    }
    const readSplit = () => [...splitBody.querySelectorAll("tr")].map(row => {
        const data = {}; row.querySelectorAll("[data-field]").forEach(control => data[control.dataset.field] = control.value); return data;
    }).filter(row => row.type);
    $("addSplit").addEventListener("click", () => addSplitRow());

    const readContainers = () => [...containerBody.querySelectorAll("tr")].map(row => {
        const data = {}; row.querySelectorAll("input").forEach(input => data[input.dataset.field] = input.value); return data;
    });
    $("addContainer").addEventListener("click", () => addContainerRow());

    function parseCombined(text, separator) {
        const value = String(text || "").trim();
        const at = value.indexOf(separator);
        return at < 0 ? [value, ""] : [value.slice(0, at).trim(), value.slice(at + separator.length).trim()];
    }
    function setCanonical(name, value) { if (form.elements[name]) form.elements[name].value = value == null ? "" : String(value); }
    function canonical(name) { return form.elements[name]?.value || ""; }
    function syncModeToCanonical(mode = $("f_mode").value) {
        const get = id => $(id)?.value || "";
        if (mode === "sea") {
            setCanonical("vessel_or_flight", [get("seaVessel"), get("seaVoyage")].filter(Boolean).join(" / "));
            ["shipper_name", "consignee_name", "port_of_loading", "port_of_discharge", "hs_code", "total_packages", "total_gross_weight", "measurement_cbm", "incoterm"].forEach(name => setCanonical(name, form.elements[name]?.value || ""));
        } else {
            const controls = [...form.querySelectorAll(`[data-mode-copy]`)];
            controls.forEach(input => { const name = input.dataset.modeCopy; if (input.closest(`[data-mode-section="${mode}"]`)) setCanonical(name, input.value); });
            if (mode === "air") setCanonical("vessel_or_flight", [get("airline"), get("flightNo")].filter(Boolean).join(" · "));
            if (mode === "land") setCanonical("vessel_or_flight", get("truckPlate"));
        }
        const modeBl = mode === "air" ? $("airBl") : mode === "land" ? $("landBl") : null;
        if (modeBl) setCanonical("bl_awb_no", modeBl.value);
        else if (mode === "sea") setCanonical("bl_awb_no", $("f_bl_awb_no").value);
    }
    function populateModeControls(mode) {
        const vessel = canonical("vessel_or_flight");
        if (mode === "sea") {
            const [one, two] = parseCombined(vessel, " / "); $("seaVessel").value = one; $("seaVoyage").value = two;
            names.filter(name => name !== "vessel_or_flight").forEach(name => { if (form.elements[name] && name !== "bl_awb_no") form.elements[name].value = canonical(name); });
            $("f_bl_awb_no").value = canonical("bl_awb_no");
        } else {
            form.querySelectorAll(`[data-mode-copy]`).forEach(input => { if (input.closest(`[data-mode-section="${mode}"]`)) input.value = canonical(input.dataset.modeCopy); });
            if (mode === "air") {
                const [airline, flight] = parseCombined(vessel, " · "); $("airline").value = airline; $("flightNo").value = flight; $("airBl").value = canonical("bl_awb_no");
            } else { $("truckPlate").value = vessel; $("landBl").value = canonical("bl_awb_no"); }
        }
    }

    function setMode(mode, preserve = true) {
        if (!["sea", "air", "land"].includes(mode)) mode = "sea";
        if (preserve) syncModeToCanonical($("f_mode").value);
        $("f_mode").value = mode;
        document.querySelectorAll("[data-mode]").forEach(button => {
            const active = button.dataset.mode === mode; button.classList.toggle("selected", active); button.setAttribute("aria-pressed", String(active));
            button.textContent = (active ? "✓ " : "") + button.dataset.mode[0].toUpperCase() + button.dataset.mode.slice(1);
        });
        document.querySelectorAll("[data-mode-section]").forEach(section => section.hidden = section.dataset.modeSection !== mode);
        const route = $("routeCaption"); route.textContent = mode === "sea" ? t("Sea freight") : mode === "air" ? t("Air freight") : t("Land freight");
        const importOption = [...$("f_transaction_type").options].find(option => option.value === "import");
        if (importOption) importOption.textContent = mode === "land" ? t("Import (inland leg)") : t("Import");
        $("landHint").hidden = mode !== "land";
        $("f_bl_awb_no").required = mode === "sea";
        $("airBl").required = mode === "air";
        $("truckPlate").required = mode === "land";
        populateModeControls(mode);
        updateChecks();
    }
    document.querySelectorAll("[data-mode]").forEach(button => button.addEventListener("click", () => setMode(button.dataset.mode)));
    form.addEventListener("input", event => {
        if (event.target.id === "f_bl_awb_no" || event.target.id === "airBl" || event.target.id === "landBl") {
            syncModeToCanonical(); clearTimeout(duplicateTimer); duplicateState = "checking"; updateChecks(); duplicateTimer = setTimeout(checkDuplicate, 350);
        } else updateChecks();
    });
    form.addEventListener("change", updateChecks);

    function setReview(mode = "manual") {
        source = mode;
        $("startCard").hidden = true; $("startFooter").hidden = true;
        $("shipForm").hidden = false; $("pageSubtitle").textContent = mode === "document" ? t("Auto-read draft · Confirm extracted values before saving") : t("Manual entry · Complete the draft, then review and save");
        $("pageState").textContent = mode === "document" ? t("Auto-read draft") : t("Manual draft");
        $("stepOne").classList.add("complete"); $("stepOne").classList.remove("active"); $("stepTwo").classList.add("active");
        $("checksIntro").textContent = mode === "document" ? t("Auto-read is a starting point. Confirm the draft against the source document.") : t("Manual draft · Completeness and amount checks. No document extraction was used.");
        $("extractionCard").hidden = mode !== "document";
        $("sourceDocument").hidden = !selectedFile;
        if (selectedFile) { setText($("sourceFileName"), selectedFile.name); setText($("sourceFileMeta"), `PDF · ${(selectedFile.size / 1024 / 1024).toFixed(1)} MB · Draft attachment`); }
        $("pageMessage").textContent = t("Unsaved draft · Complete required details before saving");
        $("saveBtn").disabled = false;
        setMode($("f_mode").value || "sea", false);
        updateChecks();
        window.scrollTo({ top: 0, behavior: "smooth" });
    }

    function fillForm(data) {
        const f = data.form || {};
        names.forEach(name => setCanonical(name, f[name]));
        setCanonical("transaction_type", f.transaction_type || "");
        syncNewClient();
        clientTyped = false;
        setCanonical("client_id", f.client_id || (newClientName() ? "new" : ""));
        syncNewClient();
        $("f_client_search").value = canonical("client_id") === "new" ? newClientName() : canonical("client_id") ? $("f_client_id").selectedOptions[0].textContent.trim() : "";
        setCanonical("mode", f.mode || "sea");
        containerBody.replaceChildren(); (f.containers || []).forEach(addContainerRow);
        if (!(f.containers || []).length) addContainerRow();
        splitBody.replaceChildren(); (data.documents || []).forEach(addSplitRow);
        $("splitCard").hidden = !(data.documents || []).length;
        const hint = $("clientHint");
        hint.hidden = false;
        hint.classList.toggle("warn", !f.client_id);
        hint.textContent = canonical("client_id") === "new" ? t("Client not on file yet. It will be added to Client Management when you save this shipment. If it is an existing client under another name, choose it above.") : f.client_id ? t("Client suggestion matched from the shipper or consignee. Confirm the selected client.") : `Client not matched. Select an existing client to continue. Extracted consignee: ${f.consignee_name || "Not found"}`;
        const checks = $("checkList"), warnings = $("warningList"); checks.replaceChildren(); warnings.replaceChildren();
        (data.checks || []).forEach(check => { const li = document.createElement("li"); li.className = check.ok ? "ok" : "bad"; li.textContent = `${check.ok ? "✓ " : "! "}${check.name}`; checks.append(li); });
        (data.warnings || []).forEach(warning => { const li = document.createElement("li"); li.className = "warn"; li.textContent = warning; warnings.append(li); });
        extractedHsNeedsConfirmation = !!f.hs_code;
        $("hsConfirmWrap").hidden = !extractedHsNeedsConfirmation;
        $("hsConfirm").checked = false;
        setMode(f.mode || "sea", false);
        if (canonical("bl_awb_no")) { duplicateState = "checking"; checkDuplicate(); }
    }

    function parseNumber(value) { if (!String(value || "").trim()) return null; const number = Number(String(value).replace(/[,\s]/g, "")); return Number.isFinite(number) ? number : null; }
    /* New client (admins): the consignee on imports, the shipper on exports. It is created only when the shipment is saved. */
    let clientTyped = false; // true once the user picks or types a client, so it no longer follows the consignee / shipper
    function newClientName() {
        if (!$("newClientOption")) return "";
        const name = (clientTyped ? $("f_client_search").value : canonical(canonical("transaction_type") === "export" ? "shipper_name" : "consignee_name")).trim();
        const onFile = [...$("f_client_id").options].some(option => option.value && option.value !== "new" && option.textContent.trim().toLowerCase() === name.toLowerCase());
        return onFile ? "" : name;
    }
    function syncNewClient() {
        const option = $("newClientOption");
        if (!option) return;
        const name = newClientName();
        option.hidden = !name;
        option.textContent = name ? `New client: ${name}` : "";
        if (canonical("client_id") === "new" && !clientTyped) $("f_client_search").value = name;
        if (!name && canonical("client_id") === "new") { setCanonical("client_id", ""); $("clientHint").hidden = true; }
    }
    function requiredComplete() {
        syncModeToCanonical();
        const mode = $("f_mode").value;
        return !!canonical("client_id") && !!canonical("transaction_type") && (mode === "land" ? !!canonical("vessel_or_flight").trim() : !!canonical("bl_awb_no").trim());
    }
    function updateChecks() {
        if (form.hidden) return;
        syncModeToCanonical();
        syncNewClient();
        const mode = $("f_mode").value;
        const bL = canonical("bl_awb_no").trim();
        const clientOk = !!canonical("client_id");
        const requiredOk = clientOk && !!canonical("transaction_type") && (mode === "land" ? !!canonical("vessel_or_flight").trim() : !!bL);
        const invoice = parseNumber(canonical("invoice_value"));
        const freight = parseNumber(canonical("freight_amount"));
        const fob = parseNumber(canonical("fob_value"));
        const amountsPresent = [invoice, freight, fob].some(value => value !== null);
        const amountsPositive = [invoice, freight, fob].filter(value => value !== null).every(value => value > 0);
        const arithmeticKnown = invoice !== null && freight !== null && fob !== null;
        const arithmeticOk = !arithmeticKnown || Math.abs(invoice - freight - fob) < 0.02;
        const duplicateOk = duplicateState !== "duplicate";
        const hsOk = !extractedHsNeedsConfirmation || $("hsConfirm").checked;
        const rows = [
            { ok: requiredOk, title: requiredOk ? t("Required details complete") : t("Complete required details"), detail: mode === "land" ? t("Choose a client and enter a truck plate.") : "Choose a client, transaction type and unique B/L or AWB." },
            ...(bL ? [{ ok: duplicateState === "clear", title: duplicateState === "checking" ? "Checking B/L or AWB" : duplicateState === "duplicate" ? "Duplicate B/L or AWB number" : duplicateState === "unknown" ? "Could not check B/L or AWB" : "B/L or AWB number is available", detail: duplicateState === "duplicate" ? `This number belongs to ${window.duplicateReference || "an existing shipment"}.` : duplicateState === "unknown" ? t("Retry the check when the connection is available.") : t("Duplicate numbers are checked again before saving.") }] : []),
            ...(amountsPresent ? [{ ok: amountsPositive, title: amountsPositive ? t("Amounts are positive") : t("Review entered amounts"), detail: t("Invoice, freight and FOB values must be greater than zero when entered.") }] : []),
            ...(arithmeticKnown ? [{ ok: arithmeticOk, title: arithmeticOk ? t("Arithmetic matches") : t("Arithmetic needs review"), detail: `FOB ${fob.toLocaleString()} + freight ${freight.toLocaleString()} ${arithmeticOk ? "matches" : "does not match"} invoice ${invoice.toLocaleString()} (${canonical("currency") || "USD"}). Draft check only; no FX conversion or universal Incoterm rule is applied.` }] : []),
            ...(extractedHsNeedsConfirmation ? [{ ok: hsOk, title: hsOk ? "HS classification confirmed" : "HS code extracted — confirm classification", detail: t("The extracted code is a suggestion from the PDF, not a verified classification.") }] : []),
        ];
        const host = $("checksDynamic"); host.replaceChildren();
        rows.forEach(row => { const item = document.createElement("div"); item.className = `check-item ${row.ok ? "ok" : "warn"}`; const title = document.createElement("strong"); title.textContent = `${row.ok ? "✓" : "!"} ${row.title}`; const detail = document.createElement("p"); detail.textContent = row.detail; item.append(title, detail); host.append(item); });
        const duplicateMessage = $("duplicateMessage");
        duplicateMessage.hidden = duplicateState !== "duplicate";
        duplicateMessage.textContent = duplicateState === "duplicate" ? `This number is already used by ${window.duplicateReference || "another shipment"}.` : "";
        const duplicateControl = mode === "air" ? $("airBl") : mode === "land" ? $("landBl") : $("f_bl_awb_no");
        duplicateControl.setAttribute("aria-invalid", duplicateState === "duplicate" ? "true" : "false");
        $("checksBadge").textContent = rows.every(row => row.ok) ? t("Ready to save") : t("Action needed");
        $("checksBadge").classList.toggle("passed", rows.every(row => row.ok));
        // The server enforces required fields, duplicate IDs and numeric ranges. The amount equation is advisory because some invoices include insurance, taxes, or other charges.
        saveButton.disabled = !requiredComplete() || !duplicateOk || !hsOk;
        if (duplicateState === "duplicate") setStatus(`Unsaved draft · Correct the duplicate B/L or AWB before saving`, true);
        else if (!clientOk) setStatus(t("Unsaved draft · Select or enter a client before saving"));
        else if (!requiredOk) setStatus(mode === "land" ? t("Unsaved draft · Enter a truck plate before saving") : "Unsaved draft · Enter the B/L or AWB number before saving");
        else if (!hsOk) setStatus(t("Unsaved draft · Confirm the extracted HS classification"));
        else if (rows.some(row => !row.ok)) setStatus(t("Unsaved draft · Review the highlighted checks"));
        else setStatus(t("Unsaved draft · Required details are ready for review"));
    }

    async function checkDuplicate() {
        syncModeToCanonical();
        const value = canonical("bl_awb_no").trim();
        if (!value) { duplicateState = "clear"; window.duplicateReference = ""; updateChecks(); return; }
        duplicateState = "checking"; updateChecks();
        const body = new FormData(); body.append("bl_awb_no", value);
        try {
            const result = await postJson(endpoint + "?ajax=check-bl", body);
            if (canonical("bl_awb_no").trim() !== value) return;
            duplicateState = result.duplicate ? "duplicate" : "clear";
            window.duplicateReference = result.reference_no || "";
        } catch (_) { duplicateState = "unknown"; }
        updateChecks();
    }

    function showUploadFailure(message) {
        readFailure = true;
        $("manualBtn").disabled = false;
        $("uploadFeedback").textContent = `We couldn’t read this document. ${message || "No shipment has been saved."}`;
        $("uploadFeedback").className = "upload-feedback error";
        $("uploadActions").hidden = false;
        $("uploadNote").textContent = t("Continue manually to keep this PDF as a draft attachment. It is saved only when you save the shipment.");
        $("cancelUpload").hidden = true;
        $("progressTrack").hidden = true;
        $("pageMessage").textContent = t("Reading failed · No shipment has been saved");
    }
    function uploadAndRead() {
        if (!selectedFile) return;
        if (selectedFile.size > 25 * 1024 * 1024) { showUploadFailure(t("The file is larger than 25 MB.")); return; }
        if (selectedFile.type && selectedFile.type !== "application/pdf") { showUploadFailure(t("Only PDF files are accepted.")); return; }
        readFailure = false;
        $("manualBtn").disabled = true;
        $("uploadState").hidden = false; $("dropZone").hidden = true; $("uploadActions").hidden = true; $("cancelUpload").hidden = false;
        $("progressTrack").hidden = false; $("uploadProgress").style.width = "0%";
        $("uploadFeedback").className = "upload-feedback"; $("uploadFeedback").textContent = t("Uploading document…");
        $("uploadNote").textContent = t("Please keep this page open.");
        $("pageMessage").textContent = t("Upload in progress · Review is available after reading");
        const data = new FormData(); data.append("file", selectedFile);
        const xhr = new XMLHttpRequest(); readRequest = xhr; xhr.open("POST", endpoint + "?ajax=extract"); xhr.setRequestHeader("X-CSRF-Token", csrf); xhr.timeout = 190000;
        xhr.upload.addEventListener("progress", event => { if (!event.lengthComputable) return; const percent = Math.round(event.loaded / event.total * 100); $("uploadProgress").style.width = `${percent}%`; $("uploadFeedback").textContent = percent >= 100 ? t("Reading document…") : `Uploading document… ${percent}%`; $("pageMessage").textContent = `Upload in progress · ${percent}% uploaded`; });
        xhr.addEventListener("load", () => {
            readRequest = null;
            let result;
            try { result = JSON.parse(xhr.responseText); } catch (_) { showUploadFailure(t("The server returned an unreadable response.")); return; }
            if (xhr.status < 200 || xhr.status >= 300) { showUploadFailure(result.error || t("No shipment has been saved.")); return; }
            $("uploadFeedback").className = "upload-feedback success"; $("uploadFeedback").textContent = `Upload complete · ${(selectedFile.size / 1024 / 1024).toFixed(1)} MB received`;
            $("uploadFeedback").textContent += " · Document read successfully"; $("cancelUpload").hidden = true; $("progressTrack").hidden = true;
            fillForm(result); setReview("document");
        });
        xhr.addEventListener("error", () => { readRequest = null; showUploadFailure("A network error interrupted document reading."); });
        xhr.addEventListener("timeout", () => { readRequest = null; showUploadFailure(t("Document reading timed out. You can retry or continue manually.")); });
        xhr.addEventListener("abort", () => { readRequest = null; $("manualBtn").disabled = false; $("uploadFeedback").textContent = t("Upload cancelled. Choose the PDF again or continue with manual entry."); $("uploadActions").hidden = false; $("cancelUpload").hidden = true; $("pageMessage").textContent = t("Upload cancelled · No shipment has been saved"); });
        xhr.send(data);
    }

    $("browseBtn").addEventListener("click", event => { event.stopPropagation(); fileInput.click(); });
    $("dropZone").addEventListener("click", () => fileInput.click());
    $("dropZone").addEventListener("keydown", event => { if (event.key === "Enter" || event.key === " ") { event.preventDefault(); fileInput.click(); } });
    $("dropZone").addEventListener("dragover", event => { event.preventDefault(); $("dropZone").classList.add("dragging"); });
    $("dropZone").addEventListener("dragleave", () => $("dropZone").classList.remove("dragging"));
    $("dropZone").addEventListener("drop", event => { event.preventDefault(); $("dropZone").classList.remove("dragging"); const file = event.dataTransfer.files[0]; if (file) selectFile(file); });
    function selectFile(file) {
        selectedFile = file;
        $("fileName").textContent = file.name; $("fileMeta").textContent = `PDF · ${(file.size / 1024 / 1024).toFixed(1)} MB · ${file.size > 25 * 1024 * 1024 ? "Over the 25 MB limit" : "Within 25 MB limit"}`;
        $("uploadState").hidden = false; $("dropZone").hidden = true;
        const isPdf = file.type === "application/pdf" || file.name.toLocaleLowerCase().endsWith(".pdf");
        if (file.size > 25 * 1024 * 1024) { selectedFile = null; showUploadFailure(t("The file is larger than 25 MB.")); }
        else if (!isPdf) { selectedFile = null; showUploadFailure(t("Only PDF files are accepted.")); }
        else uploadAndRead();
    }
    fileInput.addEventListener("change", () => { if (fileInput.files[0]) selectFile(fileInput.files[0]); });
    $("cancelUpload").addEventListener("click", () => { if (readRequest) readRequest.abort(); });
    $("retryRead").addEventListener("click", uploadAndRead);
    $("manualAfterFailure").addEventListener("click", () => { resetDraft(); setReview("manual"); $("pageMessage").textContent = t("Preparing an unsaved draft · No shipment record yet"); });
    $("manualBtn").addEventListener("click", () => { resetDraft(); setReview("manual"); });

    function resetDraft() {
        form.reset(); splitBody.replaceChildren(); $("splitCard").hidden = true; containerBody.replaceChildren(); addContainerRow();
        names.forEach(name => setCanonical(name, "")); setCanonical("transaction_type", "import"); setCanonical("mode", "sea");
        $("f_client_id").value = ""; $("f_client_search").value = ""; clientTyped = false; $("f_transaction_type").value = "import"; $("f_currency").value = "USD"; $("f_mode").value = "sea";
        $("clientHint").hidden = true; $("landHint").hidden = true; $("hsConfirmWrap").hidden = true; $("hsConfirm").checked = false;
        extractedHsNeedsConfirmation = false; duplicateState = "clear"; window.duplicateReference = ""; saved = false;
        $("extractionCard").hidden = true; $("checkList").replaceChildren(); $("warningList").replaceChildren();
        populateModeControls("sea");
    }

    $("hsConfirm").addEventListener("change", updateChecks);
    $("f_client_search").addEventListener("input", () => {
        clientTyped = true;
        const name = $("f_client_search").value.trim();
        const match = [...$("f_client_id").options].find(option => option.value && option.value !== "new" && option.textContent.trim().toLowerCase() === name.toLowerCase());
        syncNewClient();
        setCanonical("client_id", match ? match.value : newClientName() ? "new" : "");
        const hint = $("clientHint");
        hint.hidden = !name || !!match;
        hint.classList.add("warn");
        hint.textContent = canonical("client_id") === "new" ? t("New client. It will be added to Client Management when you save this shipment.") : t("No active client has this name. Choose one from the list.");
        updateChecks();
    });
    $("f_transaction_type").addEventListener("change", updateChecks);
    $("f_bl_awb_no").addEventListener("blur", () => { syncModeToCanonical(); checkDuplicate(); });
    $("airBl").addEventListener("blur", () => { syncModeToCanonical(); checkDuplicate(); });
    $("landBl").addEventListener("blur", () => { syncModeToCanonical(); checkDuplicate(); });

    form.addEventListener("submit", async event => {
        event.preventDefault();
        syncModeToCanonical();
        updateChecks();
        if (!requiredComplete()) { setStatus(t("Choose a client and complete the required fields before saving"), true); return; }
        if (duplicateState === "checking") { setStatus("Wait for the B/L or AWB duplicate check to finish", true); return; }
        if (duplicateState === "duplicate") { setStatus("Correct the duplicate B/L or AWB before saving", true); return; }
        if (!form.reportValidity()) return;
        const mode = $("f_mode").value;
        const data = { client_id: canonical("client_id"), client_name: canonical("client_id") === "new" ? newClientName() : "", transaction_type: canonical("transaction_type"), mode, containers: mode === "sea" ? readContainers() : [] };
        names.forEach(name => data[name] = canonical(name));
        data.documents = readSplit();
        if (mode === "land") {
            const border = $("borderEntry").value.trim();
            if (border) data.remarks = [data.remarks, `Border or Port of Entry: ${border}`].filter(Boolean).join("\n");
        }
        const chosen = selectedFile;
        const fd = new FormData(); fd.append("data", JSON.stringify(data)); if (chosen) fd.append("file", chosen);
        if ($("f_assigned_staff")) fd.append("assigned_staff_id", $("f_assigned_staff").value);   // admins choose the owner
        if (requestPrefill) fd.append("shipment_request_id", requestPrefill.id);
        saveButton.disabled = true; saveButton.textContent = t("Saving…"); setStatus(t("Saving shipment… Controls are locked to prevent duplicate submissions"));
        try {
            const result = await postJson(endpoint + "?ajax=save", fd);
            saved = true;
            $("doneSplit").hidden = !(result.warning || result.split_count);
            $("doneSplit").classList.toggle("warn", !!result.warning);
            setText($("doneSplit"), result.warning || t(":p0 separate documents were saved from the PDF.", {p0: result.split_count}));
            setText($("doneRef"), result.reference_no); setText($("doneClient"), ($("f_client_id").selectedOptions[0]?.textContent || "").replace(/^New client: /, ""));
            setText($("doneMode"), `${data.transaction_type === "import" ? t("Import") : "Export"} / ${mode[0].toUpperCase() + mode.slice(1)}`);
            setText($("doneBl"), data.bl_awb_no || "—"); $("doneOpen").href = `../shipment-management/shipment_view.php?id=${encodeURIComponent(result.shipment_id)}`;
            form.hidden = true; $("startCard").hidden = true; $("startFooter").hidden = true; $("doneCard").hidden = false;
            $("pageSubtitle").textContent = t("A new shipment record is ready to view."); $("pageState").textContent = t("Shipment created"); $("stepTwo").classList.add("complete"); $("pageMessage").textContent = `Shipment saved · ${result.reference_no}`;
            window.scrollTo({ top: 0, behavior: "smooth" });
        } catch (error) {
            setStatus(error.message || t("The shipment could not be saved. Please review and try again."), true);
            saveButton.disabled = false; saveButton.textContent = t("Save Shipment");
            if (error.message && /already saved|already used|duplicate/i.test(error.message)) { duplicateState = "duplicate"; window.duplicateReference = ""; updateChecks(); }
        }
    });

    $("cancelBtn").addEventListener("click", () => {
        form.hidden = true; $("startCard").hidden = false; $("startFooter").hidden = false;
        if (requestPrefill && requestPrefill.back_url) { window.location.assign(requestPrefill.back_url); return; }
        selectedFile = null; fileInput.value = ""; $("uploadState").hidden = true; $("dropZone").hidden = false; $("manualBtn").disabled = false;
        $("pageSubtitle").textContent = ""; $("pageState").textContent = t("New shipment");
        $("stepOne").classList.remove("complete"); $("stepOne").classList.add("active"); $("stepTwo").classList.remove("active");
        resetDraft(); setText($("pageMessage"), t("No shipment saved · Choose a method to begin"));
    });

    resetDraft();

    /* Converting a client's shipment request: open the review step pre-filled from its document packet. */
    if (requestPrefill) {
        fillForm(requestPrefill.extraction || {});
        setReview("document");
        $("sourceDocument").hidden = false;
        setText($("sourceFileName"), requestPrefill.file_name || t("Client documents"));
        setText($("sourceFileMeta"), `PDF · ${((requestPrefill.file_size || 0) / 1024 / 1024).toFixed(1)} MB · From client request ${requestPrefill.reference}`);
        $("pageState").textContent = `Client request ${requestPrefill.reference}`;
        $("pageSubtitle").textContent = t(":p0 sent these documents. Confirm the draft, then save to create the shipment.", {p0: requestPrefill.client_name || "Client"});
        updateChecks();
    }
});
