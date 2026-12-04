<p {{ $attributes->merge(['class' => 'flex items-start gap-1 text-xs text-gray-500 dark:text-gray-400']) }}>
    <span class="icon-information shrink-0 text-base leading-none" aria-hidden="true"></span>

    <span>{{ $slot }}</span>
</p>
