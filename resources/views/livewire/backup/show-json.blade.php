<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="px-5 py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative px-5 py-5"
        footerClasses="px-5 py-3 border-t border-secondary-100 dark:border-secondary-700 flex flex-col-reverse sm:flex-row sm:justify-end sm:space-x-2 sm:space-x-reverse"
    >
        <x-slot name="title">
            <div class="flex items-start justify-between w-full gap-4">
                <div class="flex items-center space-x-3 min-w-0">
                    <span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 flex-shrink-0">
                        <i class="fa fa-file-code-o"></i>
                    </span>
                    <div class="flex flex-col min-w-0">
                        <div class="flex items-center gap-2 min-w-0">
                            <h3 class="text-base font-semibold text-secondary-900 dark:text-white leading-tight truncate">
                                {{ $filename ?? 'Sauvegarde' }}
                            </h3>
                            @if($label)
                                @php
                                    $labelColor = match ($label) {
                                        'Production' => 'bg-green-100 text-green-800 border-green-200',
                                        'Recette'    => 'bg-blue-100 text-blue-800 border-blue-200',
                                        'Test'       => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                                        default      => 'bg-gray-100 text-gray-800 border-gray-200',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $labelColor }} flex-shrink-0">
                                    {{ $label }}
                                </span>
                            @endif
                        </div>
                        <span class="text-xs text-secondary-500 dark:text-secondary-400 truncate">
                            @if($deviceSerial) <span class="font-mono">{{ $deviceSerial }}</span> · @endif
                            @if($humanSize) {{ $humanSize }} · @endif
                            @if($createdAt) {{ $createdAt }} @endif
                        </span>
                    </div>
                </div>
            </div>
        </x-slot>

        <x-slot name="content">
            @if($error)
                <div class="p-4 rounded-md bg-red-50 border border-red-200 text-sm text-red-700">
                    <i class="fa fa-exclamation-triangle mr-2"></i>{{ $error }}
                </div>
            @elseif($tooLarge)
                <div class="p-4 rounded-md bg-yellow-50 border border-yellow-200 text-sm text-yellow-800">
                    <p class="font-semibold mb-1">
                        <i class="fa fa-info-circle mr-2"></i>Fichier trop volumineux pour l'aperçu
                    </p>
                    <p>
                        Le fichier dépasse la taille d'aperçu autorisée ({{ $humanSize }}).
                        Vous pouvez le télécharger pour le consulter localement.
                    </p>
                </div>
            @else
                <style>
                    .setbc-json-viewer { background-color: #1f2937; color: #bfc7d5; }
                    .setbc-json-viewer .hljs-attr,
                    .setbc-json-viewer .hljs-keyword,
                    .setbc-json-viewer .hljs-selector-tag,
                    .setbc-json-viewer .hljs-addition { color: #13ce66; }
                    .setbc-json-viewer .hljs-string,
                    .setbc-json-viewer .hljs-meta,
                    .setbc-json-viewer .hljs-name,
                    .setbc-json-viewer .hljs-type,
                    .setbc-json-viewer .hljs-symbol,
                    .setbc-json-viewer .hljs-bullet,
                    .setbc-json-viewer .hljs-variable,
                    .setbc-json-viewer .hljs-template-tag,
                    .setbc-json-viewer .hljs-template-variable { color: #c3e88d; }
                    .setbc-json-viewer .hljs-comment,
                    .setbc-json-viewer .hljs-quote,
                    .setbc-json-viewer .hljs-deletion { color: #bfcbd9; }
                    .setbc-json-viewer .hljs-title,
                    .setbc-json-viewer .hljs-number,
                    .setbc-json-viewer .hljs-literal { color: #a291f5; }
                    .setbc-json-viewer .hljs-built_in { color: #a291f5; }
                </style>

                <div
                    x-data="{
                        copied: false,
                        highlight() {
                            const el = this.$refs.jsonContent;
                            if (!el) return;
                            const apply = () => {
                                if (window.hljs && typeof window.hljs.highlightElement === 'function') {
                                    delete el.dataset.highlighted;
                                    el.classList.remove('hljs');
                                    window.hljs.highlightElement(el);
                                }
                            };
                            if (window.hljs) {
                                apply();
                                return;
                            }
                            if (!document.getElementById('hljs-cdn')) {
                                const s = document.createElement('script');
                                s.id = 'hljs-cdn';
                                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js';
                                s.onload = apply;
                                document.head.appendChild(s);
                            } else {
                                document.getElementById('hljs-cdn').addEventListener('load', apply, { once: true });
                            }
                        },
                        copy() {
                            navigator.clipboard.writeText(this.$refs.jsonContent.innerText);
                            this.copied = true;
                            setTimeout(() => this.copied = false, 1500);
                        }
                    }"
                    x-init="$nextTick(() => highlight())"
                    class="relative"
                >
                    <button
                        type="button"
                        @click="copy()"
                        class="absolute top-2 right-2 z-10 inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-secondary-700 text-white hover:bg-secondary-800 transition-colors"
                    >
                        <template x-if="!copied">
                            <span><i class="fa fa-copy mr-1"></i>Copier</span>
                        </template>
                        <template x-if="copied">
                            <span><i class="fa fa-check mr-1"></i>Copié</span>
                        </template>
                    </button>

                    <pre class="setbc-json-viewer rounded-md overflow-auto text-xs leading-relaxed font-mono m-0" style="max-height: 60vh;"><code
                        x-ref="jsonContent"
                        class="language-json block p-4"
                    >{{ $jsonPretty }}</code></pre>
                </div>
            @endif
        </x-slot>

        <x-slot name="buttons">
            <button
                type="button"
                wire:click="$emit('closeModal')"
                class="inline-flex items-center justify-center px-5 py-2 rounded-md text-sm font-semibold text-secondary-700 dark:text-secondary-200 bg-white dark:bg-secondary-700 border border-secondary-200 dark:border-secondary-600 shadow-sm hover:bg-secondary-50 dark:hover:bg-secondary-600 transition-colors"
            >
                Fermer
            </button>

            @if($downloadUrl && !$error)
                <a
                    href="{{ $downloadUrl }}"
                    class="inline-flex items-center justify-center px-5 py-2 rounded-md text-sm font-semibold text-white shadow-sm transition-colors"
                    style="background-color: #678635;"
                    onmouseover="this.style.backgroundColor='#506b27'"
                    onmouseout="this.style.backgroundColor='#678635'"
                >
                    <i class="fa fa-download mr-2"></i>Télécharger
                </a>
            @endif
        </x-slot>
    </x-custom-modal>
</div>
