<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Search,
    Plus,
    Menu,
    LogOut,
    Settings,
    Trash2,
    MessagesSquare,
    LayoutDashboard,
    FileText,
    Users,
    ChevronDown,
    X,
    Clock3,
} from '@lucide/vue';
import { computed, ref, watch, onBeforeUnmount, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import Brand from '@/components/ui/Brand.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import FlashAlerts from '@/components/ui/FlashAlerts.vue';
import { useBoundLocale } from '@/composables/useBoundLocale';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useSharedProps } from '@/composables/useSharedProps';
import { useActiveConversation } from '@/composables/useActiveConversation';

defineProps<{
    title: string;
}>();

const { app, auth, conversations, activeUrl, activeCompany } = useSharedProps();
const { t } = useI18n();
const { pendingConversationId } = useActiveConversation();

useBoundLocale();
const theme = ref(document.documentElement.dataset.theme ?? 'system');
watch(theme, (value) => {
    document.documentElement.dataset.theme = value;
    localStorage.setItem('easyinvoice-theme', value);
});
function shortcuts(e: KeyboardEvent) {
    if (document.querySelector('dialog[open]')) return;
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        open('search');
        return;
    }
    if (!e.altKey || e.ctrlKey || e.metaKey || e.repeat) return;
    if (e.code === 'KeyN') {
        e.preventDefault();
        router.get('/invoices/create');
    }
    if (e.code === 'KeyI' && activeCompany.value) {
        e.preventDefault();
        router.get('/invoices');
    }
}
onMounted(() => document.addEventListener('keydown', shortcuts));
onBeforeUnmount(() => document.removeEventListener('keydown', shortcuts));

const activeConversationId = computed(() => {
    // Highlight a streaming conversation before the route changes.
    if (pendingConversationId.value) return pendingConversationId.value;
    const match = activeUrl.value.match(/^\/conversations\/([a-zA-Z0-9-]+)/);
    return match ? match[1] : null;
});

function logout(): void {
    router.post('/logout');
}

async function deleteConversation(id: string): Promise<void> {
    const confirmDialog = useConfirmDialog();

    if (await confirmDialog.confirm(t('conversations.delete_confirm'))) {
        router.delete(`/conversations/${id}`);
    }
}

const dialog = ref<HTMLDialogElement>(),
    query = ref(''),
    panel = ref('');
const path = computed(() => activeUrl.value.split('?')[0]);
const invoicing = computed(() =>
    /^\/(invoices|proformas|credit-notes|recurring-invoices|reminders|catalog|advance-tax-documents)/.test(
        path.value,
    ),
);
const primary = computed(() => [
    ['/dashboard', 'nav.dashboard'],
    ...(activeCompany.value
        ? [
              ['/invoices', 'nav.invoices'],
              ['/clients', 'nav.clients'],
              ['/projects', 'nav.projects'],
          ]
        : [['/invoicing/company', 'nav.company']]),
    ...(auth.value.user && app.value.assistant_enabled
        ? [['/assistant', 'nav.assistant']]
        : []),
]);
const create = computed(() => [
    ['/invoices/create', 'invoices.new'],
    ...(activeCompany.value
        ? [
              ['/proformas/create', 'proformas.new'],
              ['/clients/create', 'clients.new'],
              ['/projects/create', 'projects.new'],
          ]
        : []),
]);
const secondary = computed(() =>
    activeCompany.value
        ? [
              ['/invoices?status=draft', 'ui.drafts'],
              ['/catalog', 'workspace.catalog'],
              ...(auth.value.user
                  ? [
                        ['/recurring-invoices', 'workspace.schedules'],
                        ['/reminders', 'workspace.reminder'],
                    ]
                  : []),
              ['/advance-tax-documents', 'nav.advance_tax'],
          ]
        : [],
);
const links = computed(() => [
    ...create.value,
    ...primary.value,
    ...secondary.value,
    ...(activeCompany.value
        ? [
              ['/invoicing/company', 'nav.company'],
              ['/invoicing/appearance', 'workspace.appearance'],
          ]
        : []),
    ...(auth.value.user
        ? [['/settings', 'nav.settings']]
        : [
              ['/guest/workspace', 'guest.title'],
              ['/login', 'auth.login.title'],
              ['/register', 'auth.register.title'],
          ]),
]);
const results = computed(() =>
    (panel.value === 'new' ? create.value : links.value).filter(([, key]) =>
        t(key)
            .toLocaleLowerCase()
            .includes(query.value.trim().toLocaleLowerCase()),
    ),
);
function open(name: string) {
    panel.value = name;
    query.value = '';
    dialog.value?.showModal();
    requestAnimationFrame(() => dialog.value?.querySelector('input')?.focus());
}
function selectResult() {
    const href =
        results.value[0]?.[0] ??
        (query.value.trim() && activeCompany.value
            ? '/dashboard?search=' + encodeURIComponent(query.value)
            : '');
    if (href) {
        close();
        router.get(href);
    }
}
function close() {
    dialog.value?.close();
}
watch(activeUrl, close);
function active(href: string) {
    return href === '/invoices'
        ? invoicing.value
        : path.value.startsWith(href) ||
              (href === '/assistant' && !!activeConversationId.value);
}
</script>
<template>
    <div class="shell">
        <Head :title="title" />
        <a href="#main-content" class="sr-only focus:not-sr-only">{{
            t('nav.skip_to_main')
        }}</a>
        <header class="mast">
            <div class="rail">
                <Brand href="/" />
                <button class="create hidden md:flex" @click="open('new')">
                    <Plus :size="17" />{{ t('ui.new') }}
                    <ChevronDown :size="14" />
                </button>
                <nav class="hidden lg:flex gap-1">
                    <Link
                        v-for="[href, key] in primary"
                        :key="href"
                        :href="href"
                        :class="{ active: active(href) }"
                        >{{ t(key) }}</Link
                    >
                </nav>
                <div class="ml-auto flex items-center gap-1">
                    <button
                        @click="open('search')"
                        :aria-label="t('common.search')"
                    >
                        <Search :size="18" /><kbd
                            class="hidden xl:block text-xs opacity-70"
                            >⌘ K</kbd
                        >
                    </button>
                    <template v-if="auth.user">
                        <button
                            v-if="app.assistant_enabled"
                            @click="open('history')"
                            :aria-label="t('nav.history')"
                        >
                            <MessagesSquare :size="18" />
                        </button>
                        <Link href="/settings" :aria-label="t('nav.settings')"
                            ><Settings :size="18"
                        /></Link>
                        <button
                            class="hidden md:flex"
                            @click="logout"
                            :aria-label="t('nav.logout')"
                        >
                            <LogOut :size="17" />
                        </button>
                    </template>
                    <template v-else
                        ><Link href="/login" class="hidden sm:flex">{{
                            t('auth.login.title')
                        }}</Link
                        ><Link href="/register" class="signup">{{
                            t('auth.register.title')
                        }}</Link></template
                    >
                    <button @click="open('more')" :aria-label="t('ui.more')">
                        <Menu :size="20" />
                    </button>
                </div>
            </div>
        </header>
        <div
            v-if="
                !auth.user ||
                (activeCompany && invoicing && path !== '/invoices/create')
            "
            class="border-b bg-surface-container-lowest"
            :class="{ 'hidden lg:block': auth.user }"
        >
            <div class="rail sub">
                <Link
                    v-if="!auth.user"
                    href="/guest/workspace"
                    class="flex items-center gap-2 text-primary font-semibold"
                    ><Clock3 :size="15" />{{ t('guest.title') }}</Link
                >
                <span
                    v-if="
                        !auth.user &&
                        !(
                            activeCompany &&
                            invoicing &&
                            path !== '/invoices/create'
                        )
                    "
                    class="hidden sm:block text-on-surface-variant"
                    >{{ t('guest.access') }}</span
                >
                <template
                    v-if="
                        activeCompany &&
                        invoicing &&
                        path !== '/invoices/create'
                    "
                >
                    <Link
                        v-for="[href, key] in secondary"
                        class="hidden lg:block"
                        :key="href"
                        :href="href"
                        :class="{
                            'text-primary font-bold': activeUrl === href,
                        }"
                        >{{ t(key) }}</Link
                    >
                    <Link
                        href="/invoicing/numbering"
                        class="hidden lg:block ml-auto"
                        >{{ t('invoicing_tools.title') }}</Link
                    >
                </template>
                <Link
                    v-if="!auth.user"
                    :class="{
                        'lg:hidden':
                            activeCompany &&
                            invoicing &&
                            path !== '/invoices/create',
                    }"
                    href="/guest/workspace"
                    class="ml-auto text-primary"
                    >{{ t('workspace.manage') }} →</Link
                >
            </div>
        </div>
        <main id="main-content"><FlashAlerts /><ConfirmDialog /><slot /></main>
        <nav class="bottom lg:hidden">
            <Link
                href="/dashboard"
                :aria-current="active('/dashboard') ? 'page' : undefined"
                ><LayoutDashboard />{{ t('nav.dashboard') }}</Link
            >
            <Link
                :aria-current="
                    active(activeCompany ? '/invoices' : '/invoicing/company')
                        ? 'page'
                        : undefined
                "
                :href="activeCompany ? '/invoices' : '/invoicing/company'"
                ><FileText />{{
                    activeCompany ? t('nav.invoices') : t('nav.company')
                }}</Link
            >
            <button @click="open('new')">
                <Plus class="bg-primary text-white rounded-lg" />{{
                    t('ui.new')
                }}
            </button>
            <Link
                v-if="activeCompany"
                href="/clients"
                :aria-current="active('/clients') ? 'page' : undefined"
                ><Users />{{ t('nav.clients') }}</Link
            ><Link v-else-if="!auth.user" href="/login"
                ><Users />{{ t('auth.login.title') }}</Link
            ><Link v-else href="/settings"
                ><Settings />{{ t('nav.settings') }}</Link
            >
            <button @click="open('more')"><Menu />{{ t('ui.more') }}</button>
        </nav>
        <dialog
            ref="dialog"
            aria-labelledby="menu-title"
            @close="panel = ''"
            class="palette"
            @click.self="close"
        >
            <div v-if="panel" class="p-5">
                <div class="flex items-center justify-between mb-3">
                    <strong id="menu-title">{{
                        t(panel === 'history' ? 'nav.history' : 'ui.' + panel)
                    }}</strong><button
                        :aria-label="t('ui.close')"
                        @click="close"
                    >
                        <X :size="19" />
                    </button>
                </div>
                <template v-if="panel === 'history'">
                    <Link href="/assistant" @click="close">{{
                        t('nav.new_chat')
                    }}</Link>
                    <p v-if="!conversations.length">{{ t('nav.no_chats') }}</p>
                    <div
                        v-for="chat in conversations"
                        :key="chat.id"
                        class="flex items-center"
                    >
                        <Link
                            :href="'/conversations/' + chat.id"
                            class="flex-1 truncate"
                            :class="{
                                'font-bold': activeConversationId === chat.id,
                            }"
                            @click="close"
                            >{{ chat.title }}</Link><button
                            :aria-label="t('nav.delete_chat')"
                            @click="
                                close();
                                deleteConversation(chat.id);
                            "
                        >
                            <Trash2 :size="16" />
                        </button>
                    </div>
                </template>
                <template v-else>
                    <input
                        v-if="panel === 'search'"
                        v-model="query"
                        class="w-full mb-3"
                        :placeholder="t('ui.search')"
                        :aria-label="t('ui.search')"
                        @keydown.enter.prevent="selectResult"
                    />
                    <Link
                        v-for="[href, key] in results"
                        :key="href"
                        :href="href"
                        @click="close"
                        >{{ t(key) }}</Link
                    >
                    <Link
                        v-if="query && activeCompany"
                        :href="'/dashboard?search=' + encodeURIComponent(query)"
                        @click="close"
                        >{{ t('common.search') }} · {{ query }}</Link
                    >
                    <template v-if="panel === 'more'">
                        <Link
                            v-if="activeCompany"
                            href="/invoicing/numbering"
                            >{{ t('invoicing_tools.title') }}</Link
                        >
                        <label class="flex justify-between items-center py-2"
                            >{{ t('workspace.theme')
                            }}<select v-model="theme">
                                <option
                                    v-for="value in ['light', 'dark', 'system']"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ t('workspace.' + value) }}
                                </option>
                            </select></label
                        >
                        <button v-if="auth.user" @click="logout">
                            {{ t('nav.logout') }}
                        </button>
                    </template></template
                >
            </div>
        </dialog>
    </div>
</template>
<style scoped>
.shell {
    display: flex;
    flex-direction: column;
    height: 100dvh;
}
.mast {
    background: #064c44;
    color: white;
}
.rail,
main {
    margin: auto;
    width: min(100%, 1344px);
    padding-inline: clamp(14px, 3vw, 42px);
}
.rail {
    display: flex;
    align-items: center;
    gap: 20px;
    min-height: 62px;
    font-size: 14px;
    font-weight: 500;
}
.mast :is(button, nav a, .signup, .ml-auto a) {
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    border-radius: 8px;
    padding: 8px 11px;
}
.mast button:not(.hidden),
.signup,
.mast nav a,
.mast a[aria-label] {
    display: flex;
}
.mast :is(a, button):hover,
.active,
.signup {
    background: #ffffff20;
}
.mast .create {
    background: #baf3d9;
    color: #06463d;
    font-weight: 650;
}
.sub {
    font-size: 13px;
    min-height: 40px;
    white-space: nowrap;
    overflow: auto;
}
.sub a:hover,
.palette a:hover {
    color: var(--color-primary);
    text-decoration: underline;
}
main {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    padding-top: 22px;
    overflow: hidden;
}
main > :deep(div:last-child) {
    min-height: 0;
}
.palette {
    margin: auto;
    background: var(--color-surface-container-lowest);
    color: var(--color-on-surface);
    border-radius: 16px;
    width: min(92vw, 460px);
    max-height: 80dvh;
    font-size: 14px;
}
.palette::backdrop {
    background: #071d1a66;
}
.palette a,
.palette button {
    display: block;
    padding: 10px;
    border-radius: 7px;
}
.palette a:hover,
.palette button:hover {
    background: var(--color-surface-container-low);
}
@media (max-width: 1023px) {
    .bottom {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        background: var(--color-surface-container-lowest);
        border-top: 1px solid var(--color-outline-glass);
        padding: 6px 0 calc(6px + env(safe-area-inset-bottom));
        font-size: 11px;
    }
    .bottom > * {
        display: grid;
        justify-items: center;
        align-content: start;
        text-align: center;
        gap: 3px;
    }
    .bottom [aria-current] {
        color: var(--color-primary);
        font-weight: 650;
    }
    .bottom svg {
        width: 20px;
        height: 20px;
    }
    .bottom .bg-primary {
        transform: scale(1.25);
    }
    .rail {
        gap: 12px;
        min-height: 52px;
    }
    .sub {
        min-height: 35px;
    }
    .mast .ml-auto :is(button, a) {
        padding: 6px;
        font-size: 12px;
    }
    main {
        padding-top: 12px;
    }
}
@media (max-width: 399px) {
    .mast .rail {
        gap: 3px;
        padding-inline: 8px;
    }
    .mast .rail > a {
        font-size: 15px;
    }
    .mast .ml-auto {
        gap: 0;
    }
}
</style>
