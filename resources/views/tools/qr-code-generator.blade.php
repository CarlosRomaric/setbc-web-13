<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR Code Generator - SETBC</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #f3f4f6;
            min-height: 100vh;
            padding: 2rem 1.5rem;
        }
        .container { max-width: 860px; margin: 0 auto; }
        .card {
            background: #fff;
            border-radius: 0.75rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            padding: 2rem;
            margin-bottom: 1.5rem;
        }
        h1 { font-size: 1.4rem; color: #111827; margin-bottom: 0.25rem; text-align: center; }
        p.subtitle { font-size: 0.875rem; color: #6b7280; margin-bottom: 1.5rem; text-align: center; }
        .section-label {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #374151;
            margin: 1.25rem 0 0.5rem;
        }
        .mode-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem; }
        .mode-card { position: relative; }
        .mode-card input { position: absolute; opacity: 0; }
        .mode-card label {
            display: block;
            border: 2px solid #d1d5db;
            border-radius: 0.5rem;
            padding: 0.9rem;
            cursor: pointer;
            text-align: center;
            height: 100%;
        }
        .mode-card label strong { display: block; font-size: 0.95rem; color: #111827; }
        .mode-card label span { font-size: 0.75rem; color: #6b7280; }
        .mode-card input:checked + label { border-color: #059669; background: #ecfdf5; }
        textarea, input[type="text"], input[type="number"], select {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            padding: 0.65rem 0.75rem;
            font-size: 0.95rem;
            background: #fff;
        }
        textarea { resize: vertical; min-height: 80px; }
        textarea:focus, input:focus, select:focus { outline: 2px solid #059669; border-color: transparent; }
        .row { display: flex; gap: 0.75rem; flex-wrap: wrap; }
        .row > div { flex: 1; min-width: 150px; }
        .field-label { display: block; font-size: 0.85rem; color: #374151; margin-bottom: 0.3rem; font-weight: 600; }
        .hint { font-size: 0.78rem; color: #6b7280; margin-top: 0.3rem; }
        .radios { display: flex; gap: 1.25rem; flex-wrap: wrap; }
        .radios label { font-size: 0.9rem; color: #374151; display: flex; align-items: center; gap: 0.4rem; cursor: pointer; }
        button[type="submit"] {
            background: #059669;
            color: #fff;
            border: none;
            border-radius: 0.5rem;
            padding: 0.75rem 1.5rem;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            margin-top: 1.5rem;
        }
        button[type="submit"]:hover { background: #047857; }
        .errors {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            font-size: 0.85rem;
            margin-top: 1rem;
        }
        .errors ul { margin-left: 1rem; }
        .hidden { display: none; }
        .preview-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 1rem;
            letter-spacing: 0.1em;
            color: #059669;
            background: #ecfdf5;
            border-radius: 0.4rem;
            padding: 0.4rem 0.6rem;
            display: inline-block;
            margin-top: 0.5rem;
        }
        .results { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; }
        .result-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            padding: 1.25rem;
            text-align: center;
        }
        .result-card svg { max-width: 100%; height: auto; }
        .result-value {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.8rem;
            color: #374151;
            word-break: break-all;
            margin-top: 0.6rem;
        }
        .result-card .downloads { margin-top: 0.6rem; }
        .result-card .downloads a {
            font-size: 0.8rem;
            font-weight: 600;
            color: #059669;
            text-decoration: none;
            margin: 0 0.4rem;
        }
        .result-card .downloads a:hover { text-decoration: underline; }
        .results-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .results-header h2 { font-size: 1.05rem; color: #111827; }
        .print-btn {
            background: #fff;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            padding: 0.45rem 1rem;
            font-size: 0.85rem;
            cursor: pointer;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .card, .print-btn { display: none; }
            .results { grid-template-columns: repeat(3, 1fr); }
            .result-card { break-inside: avoid; border: 1px solid #ccc; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <h1>QR Code Generator</h1>
        <p class="subtitle">Choisissez d'abord le type de code à générer</p>

        <form method="POST" action="{{ route('tools.qr-code-generator') }}">
            @csrf
            {{-- Step 1: what to generate --}}
            <div class="mode-cards">
                <div class="mode-card">
                    <input type="radio" name="mode" id="mode-text" value="text" {{ $mode === 'text' ? 'checked' : '' }}>
                    <label for="mode-text"><strong>Texte libre</strong><span>QR code à partir d'un texte quelconque</span></label>
                </div>
                <div class="mode-card">
                    <input type="radio" name="mode" id="mode-farmer" value="farmer" {{ $mode === 'farmer' ? 'checked' : '' }}>
                    <label for="mode-farmer"><strong>QR Producteur</strong><span>Ajoute « ;0;0;0 » à la fin du texte</span></label>
                </div>
                <div class="mode-card">
                    <input type="radio" name="mode" id="mode-sealed" value="sealed" {{ $mode === 'sealed' ? 'checked' : '' }}>
                    <label for="mode-sealed"><strong>QR Scellé</strong><span>Code de 14 caractères (délégation + campagne + n°)</span></label>
                </div>
            </div>

            {{-- Step 2a: free text --}}
            <div id="fields-text" class="hidden">
                <div class="section-label">Texte</div>
                <textarea name="text" placeholder="Votre texte ici..." maxlength="1000">{{ request('text') }}</textarea>
            </div>

            {{-- Step 2b: farmer --}}
            <div id="fields-farmer" class="hidden">
                <div class="section-label">Code producteur</div>
                <input type="text" name="farmer_code" maxlength="100" placeholder="Ex : 1234567890123" value="{{ request('farmer_code') }}">
                <div class="hint">« ;0;0;0 » sera ajouté automatiquement à la fin. Aperçu : <span class="preview-code" id="farmer-preview">…;0;0;0</span></div>
            </div>

            {{-- Step 2c: sealed --}}
            <div id="fields-sealed" class="hidden">
                <div class="section-label">Paramètres du scellé</div>
                <div class="row">
                    <div>
                        <label class="field-label" for="delegation">Délégation régionale</label>
                        <select name="delegation" id="delegation">
                            <option value="">-- Choisir --</option>
                            @foreach ($delegations as $identifier => $name)
                                <option value="{{ $identifier }}" {{ request('delegation') === $identifier ? 'selected' : '' }}>
                                    {{ $identifier }} - {{ $name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="field-label" for="year">Campagne</label>
                        <select name="year" id="year">
                            <option value="">-- Choisir --</option>
                            @foreach ($years as $y)
                                <option value="{{ $y }}" {{ request('year') === $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="section-label">Un scellé ou une série ?</div>
                <div class="radios">
                    <label><input type="radio" name="serie_type" value="single" {{ request('serie_type', 'single') === 'single' ? 'checked' : '' }}> Un seul scellé</label>
                    <label><input type="radio" name="serie_type" value="series" {{ request('serie_type') === 'series' ? 'checked' : '' }}> Une série de scellés</label>
                </div>

                <div id="sealed-single" class="row" style="margin-top: 0.75rem;">
                    <div>
                        <label class="field-label" for="number">Numéro du scellé</label>
                        <input type="number" name="number" id="number" min="1" max="99999999" placeholder="Ex : 1" value="{{ request('number') }}">
                    </div>
                </div>

                <div id="sealed-series" class="row hidden" style="margin-top: 0.75rem;">
                    <div>
                        <label class="field-label" for="from">Du numéro</label>
                        <input type="number" name="from" id="from" min="1" max="99999999" placeholder="Ex : 1000" value="{{ request('from') }}">
                    </div>
                    <div>
                        <label class="field-label" for="to">Au numéro</label>
                        <input type="number" name="to" id="to" min="1" max="99999999" placeholder="Ex : 1100" value="{{ request('to') }}">
                    </div>
                </div>
                <div class="hint">Le numéro est complété avec des zéros pour obtenir un code de 14 caractères. Maximum {{ $maxSeries }} scellés par série. Aperçu : <span class="preview-code" id="sealed-preview">--------------</span></div>
            </div>

            {{-- Step 3: output format --}}
            <div id="output-section" class="hidden">
                <div class="section-label">Format de sortie</div>
                <div class="radios">
                    <label><input type="radio" name="output" value="qr" {{ request('output', 'qr') === 'qr' ? 'checked' : '' }}> QR code</label>
                    <label><input type="radio" name="output" value="barcode" {{ request('output') === 'barcode' ? 'checked' : '' }}> Code-barres</label>
                    <label><input type="radio" name="output" value="both" {{ request('output') === 'both' ? 'checked' : '' }}> Les deux</label>
                </div>
            </div>

            @if ($errors && $errors->any())
                <div class="errors">
                    <ul>
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <button type="submit" id="submit-btn" class="hidden">Générer</button>
        </form>
    </div>

    @if (count($results))
        <div class="results-header">
            <h2>{{ count($results) }} code(s) généré(s)</h2>
            <button class="print-btn" onclick="window.print()">Imprimer</button>
        </div>
        <div class="results">
            @foreach ($results as $result)
                <div class="result-card">
                    @if ($result['qr'])
                        {!! $result['qr'] !!}
                    @endif
                    @if ($result['barcode'])
                        {!! $result['barcode'] !!}
                    @endif
                    <div class="result-value">{{ $result['value'] }}</div>
                    <div class="downloads">
                        @if ($result['qr'])
                            <a href="data:image/svg+xml;base64,{{ base64_encode($result['qr']) }}" download="qr-{{ Str::slug(Str::limit($result['value'], 30, '')) }}.svg">QR (SVG)</a>
                        @endif
                        @if ($result['barcode'])
                            <a href="data:image/svg+xml;base64,{{ base64_encode($result['barcode']) }}" download="barcode-{{ Str::slug(Str::limit($result['value'], 30, '')) }}.svg">Code-barres (SVG)</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<script>
    const SEQUENCE_LENGTH = {{ \App\Http\Controllers\Tools\QrCodeGeneratorController::SEALED_SEQUENCE_LENGTH }};

    function toggle(el, show) { el.classList.toggle('hidden', !show); }

    function refresh() {
        const mode = document.querySelector('input[name="mode"]:checked')?.value;
        toggle(document.getElementById('fields-text'), mode === 'text');
        toggle(document.getElementById('fields-farmer'), mode === 'farmer');
        toggle(document.getElementById('fields-sealed'), mode === 'sealed');
        toggle(document.getElementById('output-section'), !!mode);
        toggle(document.getElementById('submit-btn'), !!mode);

        const serieType = document.querySelector('input[name="serie_type"]:checked')?.value || 'single';
        toggle(document.getElementById('sealed-single'), serieType === 'single');
        toggle(document.getElementById('sealed-series'), serieType === 'series');

        updatePreviews();
    }

    function pad(n) {
        return String(n).padStart(SEQUENCE_LENGTH, '0').slice(-SEQUENCE_LENGTH);
    }

    function updatePreviews() {
        const farmerCode = document.querySelector('input[name="farmer_code"]').value.trim();
        document.getElementById('farmer-preview').textContent = (farmerCode || '…') + ';0;0;0';

        const delegation = document.getElementById('delegation').value;
        const year = document.getElementById('year').value;
        const serieType = document.querySelector('input[name="serie_type"]:checked')?.value || 'single';
        const number = serieType === 'series'
            ? document.getElementById('from').value
            : document.getElementById('number').value;
        document.getElementById('sealed-preview').textContent =
            (delegation || '··') + (year || '····') + (number ? pad(number) : '········');
    }

    document.querySelectorAll('input[name="mode"], input[name="serie_type"]').forEach(el => el.addEventListener('change', refresh));
    document.querySelectorAll('#fields-farmer input, #fields-sealed input, #fields-sealed select').forEach(el => el.addEventListener('input', updatePreviews));
    refresh();
</script>
</body>
</html>
