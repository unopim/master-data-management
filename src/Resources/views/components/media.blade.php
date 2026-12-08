@props(['name', 'url' => null])

<v-mdm-media
    name="{{ $name }}"
    url="{{ $url }}"
>
    {{ $slot }}
</v-mdm-media>

@pushOnce('scripts')
    <script type="text/x-template" id="v-mdm-media-template">
        <div>
            <slot></slot>

            <input
                v-if="removed"
                type="hidden"
                :name="name"
                value=""
            />

            <a
                v-if="url && unchanged"
                :href="url"
                download
                class="inline-block mt-1.5 text-sm text-primary-700 dark:text-primary-400"
            >
                @lang('admin::app.export.download')
            </a>
        </div>
    </script>

    <script type="module">
        app.component('v-mdm-media', {
            template: '#v-mdm-media-template',

            props: {
                name: { type: String, required: true },
                url: { type: String, default: '' },
            },

            data() {
                return {
                    seen: false,

                    removed: false,

                    unchanged: false,
                };
            },

            mounted() {
                this.observer = new MutationObserver(this.check);

                this.observer.observe(this.$el, { childList: true, subtree: true, attributes: true });

                this.check();
            },

            beforeUnmount() {
                this.observer.disconnect();
            },

            methods: {
                check() {
                    const input = Array.from(this.$el.querySelectorAll('input[type="file"]'))
                        .find(element => element.name === this.name + '[]');

                    this.seen = this.seen || Boolean(input);

                    this.removed = this.seen && ! input;

                    this.unchanged = Boolean(input) && ! input.files.length;
                },
            },
        });
    </script>
@endPushOnce
