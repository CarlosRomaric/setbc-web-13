<div class="bg-white dark:bg-secondary-800" >
    @if($formAction)

        <form wire:submit.prevent="{{ $formAction }}">
    @endif
            <div class="{{ $headerClasses }}">
                @if(isset($title))
                    <h3 class="flex items-center text-lg leading-6 font-medium text-secondary-900 dark:text-white">
                        {{ $title }}
                    </h3>
                @endif

                @if(isset($subtitle))
                    <div class="mt-2">
                        <p class="text-sm leading-5 text-secondary-500 dark:text-secondary-400">
                            {{ $subtitle }}
                        </p>
                    </div>
                @endif
            </div>

            @if(isset($content))
                <div class="{{ $contentClasses }}">
                    {{ $content }}
                </div>
            @endif

            <div class="{{ $footerClasses }}">
                {{ $buttons ?? null }}
            </div>
    @if($formAction)
        </form>
    @endif
</div>
