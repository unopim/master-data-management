{{--
    Wraps a core media tile holding a record file. A stored item carries no public path, so the tile posts nothing
    for it; this posts an empty value once the item is removed, and links the stored file while it is unchanged.
--}}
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
