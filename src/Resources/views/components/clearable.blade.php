{{--
    Adds a clear-all button to the multiselect it wraps (the plain and the async admin multiselect).
    The control is left as it is; the button empties its selection.
--}}
@props(['label' => trans('masterdata::app.components.clear-all')])

<v-mdm-clearable label="{{ $label }}">
    {{ $slot }}
</v-mdm-clearable>

@pushOnce('scripts')
    <script type="text/x-template" id="v-mdm-clearable-template">
        <div class="relative">
            <slot></slot>

            <span
                v-if="ready && hasSelection"
                role="button"
                tabindex="0"
                :aria-label="label"
                :title="label"
                @mousedown.prevent.stop="clear"
                @keydown.enter.prevent.stop="clear"
                class="icon-cancel absolute right-7 top-2.5 z-10 cursor-pointer text-xl leading-none text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white"
            ></span>
        </div>
    </script>

    <script type="module">
        app.component('v-mdm-clearable', {
            template: '#v-mdm-clearable-template',

            props: {
                label: {
                    type: String,
                    required: true,
                },
            },

            data() {
                return {
                    ready: false,
                };
            },

            mounted() {
                // The wrapped control mounts after this component first renders, so look for it once it exists.
                this.ready = true;
            },

            computed: {
                hasSelection() {
                    return this.handlers().some(handler => Array.isArray(handler.selectedValue) && handler.selectedValue.length > 0);
                },
            },

            methods: {
                handlers(vnode = this.$.subTree, found = []) {
                    if (! vnode) {
                        return found;
                    }

                    if (vnode.component) {
                        // Both core handlers keep their selection in `selectedValue`; Vue swaps their template id for
                        // the resolved markup, so the state is what tells them apart.
                        if (vnode.component.data && 'selectedValue' in vnode.component.data) {
                            found.push(vnode.component.proxy);
                        }

                        this.handlers(vnode.component.subTree, found);
                    }

                    if (Array.isArray(vnode.children)) {
                        vnode.children.forEach(child => this.handlers(child, found));
                    }

                    return found;
                },

                clear() {
                    this.handlers().forEach(handler => {
                        handler.selectedValue = [];
                    });
                },
            },
        });
    </script>
@endPushOnce
