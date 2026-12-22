<script setup lang="ts">
/**
 * The command runner's script editor (CodeMirror 6): one artisan command per
 * line, coloured (command, --options, =values, arguments, # comments), with
 * suggestions (Ctrl+Space; commands at the start of a line, then the
 * command's options and arguments, tenant ids after --tenant=, feature names
 * after tenants:feature, entity slugs for entity arguments), help on hover,
 * and unknown commands underlined with "¿Quiso decir …?".
 *
 * Loaded on demand (defineAsyncComponent) so CodeMirror stays out of the
 * other Admin pages. `insert()` and `insertLines()` let the insert panel
 * write at the cursor.
 */
import { autocompletion, closeBrackets, completionKeymap, type Completion, type CompletionContext, type CompletionResult } from '@codemirror/autocomplete';
import { defaultKeymap, history, historyKeymap } from '@codemirror/commands';
import { HighlightStyle, StreamLanguage, syntaxHighlighting, type StringStream } from '@codemirror/language';
import { linter, lintGutter, type Diagnostic } from '@codemirror/lint';
import { EditorState } from '@codemirror/state';
import { EditorView, highlightActiveLine, highlightActiveLineGutter, hoverTooltip, keymap, lineNumbers, placeholder, type Tooltip } from '@codemirror/view';
import { tags } from '@lezer/highlight';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTrans } from '@/admin/lib/i18n';
import type { CommandHelp, CommandHelpOption, ScriptVocabulary } from '@/admin/types/models/AdminCommandRun';
import { closest, commandSpan } from './script';

const props = defineProps<{
    modelValue: string;
    vocabulary: ScriptVocabulary;
    /** Errors the server found, by line number. */
    lineErrors?: Record<number, string>;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
    /** The line the cursor is on (1-based) and whether it is at its end. */
    cursor: [position: { line: number; atEnd: boolean }];
}>();

const __ = useTrans();
const host = ref<HTMLDivElement | null>(null);
let view: EditorView | null = null;

const commandsByName = (): Map<string, CommandHelp> => new Map(props.vocabulary.help.map((command) => [command.name, command]));
let commands = commandsByName();
watch(() => props.vocabulary.help, () => (commands = commandsByName()));

/* Highlighting ------------------------------------------------------------ */

type TokenState = { atStart: boolean; afterOption: boolean };

const scriptLanguage = StreamLanguage.define<TokenState>({
    name: 'artisan-script',
    startState: () => ({ atStart: true, afterOption: false }),
    token(stream: StringStream, state: TokenState): string | null {
        if (stream.sol()) {
            state.atStart = true;
            state.afterOption = false;
        }

        if (stream.eatSpace()) {
            return null;
        }

        if (state.atStart && stream.peek() === '#') {
            stream.skipToEnd();

            return 'comment';
        }

        if (state.atStart) {
            // `php artisan ` and `artisan ` are dropped by the runner.
            if (stream.match(/^(?:php\s+)?artisan(?=\s)/)) {
                return 'prefix';
            }

            stream.match(/^\S+/);
            state.atStart = false;

            return 'command';
        }

        if (state.afterOption && stream.eat('=')) {
            state.afterOption = false;
            stream.match(/^"(?:[^"\\]|\\.)*"?/) || stream.match(/^'[^']*'?/) || stream.match(/^\S*/);

            return 'value';
        }

        if (stream.match(/^--?[A-Za-z][\w:-]*/)) {
            state.afterOption = true;

            return 'option';
        }

        state.afterOption = false;
        stream.match(/^"(?:[^"\\]|\\.)*"?/) || stream.match(/^'[^']*'?/) || stream.match(/^\S+/);

        return 'argument';
    },
    tokenTable: {
        comment: tags.lineComment,
        prefix: tags.processingInstruction,
        command: tags.keyword,
        option: tags.propertyName,
        value: tags.attributeValue,
        argument: tags.atom,
    },
});

const highlight = HighlightStyle.define([
    { tag: tags.lineComment, color: '#64748b', fontStyle: 'italic' },
    { tag: tags.processingInstruction, color: '#94a3b8' },
    { tag: tags.keyword, color: '#6ee7b7' },
    { tag: tags.propertyName, color: '#7dd3fc' },
    { tag: tags.attributeValue, color: '#bae6fd' },
    { tag: tags.atom, color: '#fcd34d' },
]);

const theme = EditorView.theme({
    '&': { backgroundColor: '#0f172a', color: '#e2e8f0', fontSize: '14px', minHeight: '22rem' },
    '&.cm-focused': { outline: 'none' },
    '.cm-scroller': { fontFamily: "'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace", lineHeight: '1.85' },
    '.cm-content': { caretColor: '#6ee7b7', padding: '14px 0' },
    '.cm-cursor': { borderLeftColor: '#6ee7b7' },
    '.cm-gutters': { backgroundColor: '#0f172a', color: '#64748b', border: 'none' },
    '.cm-lineNumbers .cm-gutterElement': { padding: '0 14px 0 10px', minWidth: '2.5rem' },
    '.cm-activeLine': { backgroundColor: 'rgba(16, 185, 129, 0.08)' },
    '.cm-activeLineGutter': { backgroundColor: 'rgba(16, 185, 129, 0.08)', color: '#cbd5e1' },
    '&.cm-focused .cm-selectionBackground, .cm-selectionBackground, ::selection': { backgroundColor: 'rgba(110, 231, 183, 0.25) !important' },
    '.cm-placeholder': { color: '#475569' },
    '.cm-tooltip': { border: 'none', borderRadius: '12px', overflow: 'hidden', boxShadow: '0 12px 32px rgba(0, 0, 0, 0.35)' },
    '.cm-tooltip-hover': { backgroundColor: '#ffffff', color: '#0f172a' },
    '.cm-tooltip-autocomplete': { backgroundColor: '#1e293b', border: '1px solid #334155' },
    '.cm-tooltip-autocomplete > ul': { fontFamily: "'JetBrains Mono', ui-monospace, monospace", fontSize: '13px', maxHeight: '18rem' },
    '.cm-tooltip-autocomplete > ul > li': { padding: '4px 12px !important', color: '#e2e8f0' },
    '.cm-tooltip-autocomplete > ul > li[aria-selected]': { backgroundColor: '#065f46', color: '#ffffff' },
    '.cm-completionDetail': { fontFamily: 'Inter, ui-sans-serif, sans-serif', fontSize: '11px', fontStyle: 'normal', color: '#94a3b8', marginLeft: '12px' },
    '.cm-tooltip-autocomplete > ul > li[aria-selected] .cm-completionDetail': { color: '#a7f3d0' },
    '.cm-completionInfo': { backgroundColor: '#ffffff', color: '#334155', fontFamily: 'Inter, ui-sans-serif, sans-serif', fontSize: '12px', padding: '8px 12px', maxWidth: '22rem' },
    '.cm-diagnostic': { fontFamily: 'Inter, ui-sans-serif, sans-serif', fontSize: '12px' },
    '.cm-tooltip-lint': { backgroundColor: '#ffffff', color: '#0f172a' },
    '.cm-lintRange-error': { backgroundImage: 'none', textDecoration: 'underline wavy #f87171', textUnderlineOffset: '4px' },
    '.cm-lintRange-warning': { backgroundImage: 'none', textDecoration: 'underline wavy #fbbf24', textUnderlineOffset: '4px' },
    '.cm-gutter-lint': { width: '1rem' },
}, { dark: true });

/* Reading a line ------------------------------------------------------------ */

type Word = { from: number; to: number; text: string };

/** The whitespace-separated words of a line, with their offsets in it (quotes keep spaces). */
function words(text: string): Word[] {
    const found: Word[] = [];
    const pattern = /(?:"(?:[^"\\]|\\.)*"?|'[^']*'?|[^\s"']+)+/g;
    let match: RegExpExecArray | null;

    while ((match = pattern.exec(text)) !== null) {
        found.push({ from: match.index, to: match.index + match[0].length, text: match[0] });
    }

    return found;
}

/** The line's command and its words after it, or null for a blank or comment line. */
function parseLine(text: string): { command: Word; rest: Word[] } | null {
    const span = commandSpan(text);

    if (span === null) {
        return null;
    }

    return {
        command: { from: span.from, to: span.to, text: span.name },
        rest: words(text).filter((word) => word.from >= span.to),
    };
}

function findOption(command: CommandHelp | undefined, word: string): CommandHelpOption | undefined {
    const name = word.replace(/^-+/, '').split('=')[0];

    return command?.options.find((option) => (word.startsWith('--') ? option.name === name : option.shortcut?.split('|').includes(name)));
}

/** The argument a positional word fills: the earlier positional words count. */
function argumentAt(command: CommandHelp | undefined, rest: Word[], word: Word | null) {
    if (!command) {
        return undefined;
    }

    const before = rest.filter((other) => other.to <= (word?.from ?? Infinity) && other !== word && !other.text.startsWith('-')).length;
    const last = command.arguments[command.arguments.length - 1];

    return command.arguments[before] ?? (last?.is_array ? last : undefined);
}

const looksLikeEntity = (name: string): boolean => /entity|entidad|slug/i.test(name);
const looksLikeTenant = (name: string): boolean => /tenant/i.test(name);
const looksLikeFeature = (commandName: string, name: string): boolean => (commandName === 'tenants:feature' && name === 'feature') || /feature/i.test(name);

/* Suggestions --------------------------------------------------------------- */

function tenantCompletions(prefix: string): Completion[] {
    return props.vocabulary.tenants.map((tenant) => ({ label: `${prefix}${tenant.id}`, detail: tenant.name, type: 'constant' }));
}

function complete(context: CompletionContext): CompletionResult | null {
    const line = context.state.doc.lineAt(context.pos);
    const before = line.text.slice(0, context.pos - line.from);
    const parsed = parseLine(line.text);

    if (parsed === null && before.trimStart().startsWith('#')) {
        return null;
    }

    const current = /\S*$/.exec(before)?.[0] ?? '';
    const from = context.pos - current.length;

    // The command itself.
    if (parsed === null || context.pos - line.from <= parsed.command.to) {
        if (!current && !context.explicit) {
            return null;
        }

        return {
            from,
            options: props.vocabulary.help.map((command) => ({ label: command.name, info: command.description || undefined, type: 'function' })),
            validFor: /^[\w:-]*$/,
        };
    }

    const command = commands.get(parsed.command.text);

    // --tenant=<id>, or another option's value.
    const optionValue = /^(--?[\w:-]+)=(.*)$/.exec(current);

    if (optionValue) {
        const option = findOption(command, optionValue[1]);

        if (option && looksLikeTenant(option.name)) {
            return { from, options: tenantCompletions(`${optionValue[1]}=`), validFor: /^\S*$/ };
        }

        if (option && looksLikeEntity(option.name)) {
            return { from, options: props.vocabulary.entities.map((entity) => ({ label: `${optionValue[1]}=${entity.slug}`, detail: entity.name, type: 'constant' })), validFor: /^\S*$/ };
        }

        return null;
    }

    const optionCompletions: Completion[] = (command?.options ?? []).map((option) => ({
        label: `--${option.name}${option.accepts_value ? '=' : ''}`,
        detail: __('opción'),
        info: option.description || undefined,
        type: 'property',
        // A value comes next: offer it straight away (tenant ids).
        apply: option.accepts_value ? `--${option.name}=` : `--${option.name}`,
        boost: option.accepts_value && looksLikeTenant(option.name) ? 1 : 0,
    }));

    if (current.startsWith('-')) {
        return { from, options: optionCompletions, validFor: /^-[\w:-]*$/ };
    }

    if (!current && !context.explicit && !before.endsWith(' ')) {
        return null;
    }

    const word = current ? { from: from - line.from, to: context.pos - line.from, text: current } : null;
    const argument = argumentAt(command, parsed.rest, word);
    let values: Completion[] = [];

    if (argument && looksLikeFeature(parsed.command.text, argument.name)) {
        values = props.vocabulary.features.map((feature) => ({ label: feature.value, detail: feature.label, type: 'enum' }));
    } else if (argument && looksLikeEntity(argument.name)) {
        values = props.vocabulary.entities.map((entity) => ({ label: entity.slug, detail: entity.name, type: 'constant' }));
    } else if (argument && looksLikeTenant(argument.name)) {
        values = tenantCompletions('');
    }

    if (!values.length && !optionCompletions.length) {
        return null;
    }

    return { from, options: [...values, ...optionCompletions], validFor: /^[\w:.-]*$/ };
}

/* Help on hover ------------------------------------------------------------- */

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className: string, text = ''): HTMLElementTagNameMap[K] {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;

    return node;
}

function helpRow(grid: HTMLElement, name: string, description: string, isOption: boolean): void {
    grid.append(el('code', `font-mono ${isOption ? 'text-sky-700' : 'text-slate-900'}`, name), el('span', 'text-slate-600', description));
}

function commandTooltip(command: CommandHelp): HTMLElement {
    const box = el('div', 'w-[22rem] max-w-[80vw] px-4 py-3 font-sans text-[13px] leading-snug');
    box.append(el('p', 'font-mono font-medium text-emerald-700', command.name));

    if (command.description) {
        box.append(el('p', 'mt-1 text-slate-700', command.description));
    }

    if (command.arguments.length || command.options.length) {
        const grid = el('div', 'mt-2.5 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs');

        for (const argument of command.arguments) {
            helpRow(grid, argument.name + (argument.is_array ? '…' : ''), `${argument.description}${argument.required ? '' : ` ${__('Opcional.')}`}`.trim(), false);
        }

        for (const option of command.options) {
            helpRow(grid, `--${option.name}${option.accepts_value ? '=' : ''}${option.is_array ? '*' : ''}`, option.description, true);
        }

        box.append(grid);
    }

    return box;
}

function smallTooltip(title: string, text: string): HTMLElement {
    const box = el('div', 'max-w-[22rem] px-3 py-2 font-sans text-xs leading-snug');
    box.append(el('p', 'font-mono font-medium text-sky-700', title));

    if (text) {
        box.append(el('p', 'mt-0.5 text-slate-600', text));
    }

    return box;
}

const hoverHelp = hoverTooltip((editor, pos): Tooltip | null => {
    const line = editor.state.doc.lineAt(pos);
    const parsed = parseLine(line.text);
    const offset = pos - line.from;

    if (parsed === null) {
        return null;
    }

    const command = commands.get(parsed.command.text);

    if (offset >= parsed.command.from && offset <= parsed.command.to) {
        return command ? { pos: line.from + parsed.command.from, end: line.from + parsed.command.to, above: false, create: () => ({ dom: commandTooltip(command) }) } : null;
    }

    const word = parsed.rest.find((candidate) => offset >= candidate.from && offset <= candidate.to);

    if (!word || !command) {
        return null;
    }

    const at = { pos: line.from + word.from, end: line.from + word.to, above: false };

    if (word.text.startsWith('-')) {
        const option = findOption(command, word.text);
        const value = word.text.split('=')[1];
        const tenant = option && looksLikeTenant(option.name) ? props.vocabulary.tenants.find((candidate) => candidate.id === value) : undefined;

        return option ? { ...at, create: () => ({ dom: smallTooltip(`--${option.name}`, [option.description, tenant?.name].filter(Boolean).join(' · ')) }) } : null;
    }

    const argument = argumentAt(command, parsed.rest, word);
    const known = props.vocabulary.features.find((feature) => feature.value === word.text)?.label
        ?? props.vocabulary.entities.find((entity) => entity.slug === word.text)?.name
        ?? props.vocabulary.tenants.find((tenant) => tenant.id === word.text)?.name;

    return argument ? { ...at, create: () => ({ dom: smallTooltip(argument.name, [argument.description, known].filter(Boolean).join(' · ')) }) } : null;
});

/* Checks ---------------------------------------------------------------------- */

const checks = linter((editor): Diagnostic[] => {
    const diagnostics: Diagnostic[] = [];
    const names = [...commands.keys()];

    for (let number = 1; number <= editor.state.doc.lines; number++) {
        const line = editor.state.doc.line(number);
        const parsed = parseLine(line.text);
        const serverError = props.lineErrors?.[number];

        if (parsed === null) {
            continue;
        }

        const command = commands.get(parsed.command.text);

        if (!command) {
            const suggestion = closest(parsed.command.text, names);

            diagnostics.push({
                from: line.from + parsed.command.from,
                to: line.from + parsed.command.to,
                severity: 'error',
                message: suggestion ? __('¿Quiso decir :command?', { command: suggestion }) : __('Comando desconocido o no disponible.'),
                actions: suggestion ? [{
                    name: __('Usar :command', { command: suggestion }),
                    apply: (target, from, to) => target.dispatch({ changes: { from, to, insert: suggestion } }),
                }] : [],
            });

            continue;
        }

        for (const word of parsed.rest.filter((candidate) => candidate.text.startsWith('-'))) {
            if (!findOption(command, word.text) && !/^--?(?:no-interaction|n|quiet|q|verbose|v+|ansi|no-ansi|env)(?:=|$)/.test(word.text)) {
                diagnostics.push({ from: line.from + word.from, to: line.from + word.to, severity: 'warning', message: __(':command no tiene la opción :option.', { command: command.name, option: word.text.split('=')[0] }) });
            }
        }

        if (serverError) {
            diagnostics.push({ from: line.from, to: line.to, severity: 'error', message: serverError });
        }
    }

    return diagnostics;
}, { delay: 300 });

/* The editor ------------------------------------------------------------------ */

function reportCursor(state: EditorState): void {
    const head = state.selection.main.head;
    const line = state.doc.lineAt(head);
    emit('cursor', { line: line.number, atEnd: head === line.to });
}

onMounted(() => {
    view = new EditorView({
        parent: host.value!,
        state: EditorState.create({
            doc: props.modelValue,
            extensions: [
                lineNumbers(),
                lintGutter(),
                highlightActiveLine(),
                highlightActiveLineGutter(),
                history(),
                closeBrackets(),
                scriptLanguage,
                syntaxHighlighting(highlight),
                theme,
                autocompletion({ override: [complete], activateOnTyping: true, icons: false }),
                hoverHelp,
                checks,
                placeholder(__('# Un comando por línea, por ejemplo:\ntenants:feature --tenant=…')),
                keymap.of([...completionKeymap, ...defaultKeymap, ...historyKeymap]),
                EditorView.lineWrapping,
                EditorView.contentAttributes.of({ 'aria-label': __('Script de comandos'), spellcheck: 'false' }),
                EditorView.updateListener.of((update) => {
                    if (update.docChanged) {
                        emit('update:modelValue', update.state.doc.toString());
                    }

                    if (update.docChanged || update.selectionSet) {
                        reportCursor(update.state);
                    }
                }),
            ],
        }),
    });

    reportCursor(view.state);
});

onBeforeUnmount(() => view?.destroy());

watch(() => props.modelValue, (value) => {
    if (view && value !== view.state.doc.toString()) {
        view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: value } });
    }
});

// New server errors: check again.
watch(() => props.lineErrors, () => view?.dispatch({}));

/**
 * Writes text at the cursor, separated from the word before it by a space.
 */
function insert(text: string): void {
    if (!view) {
        return;
    }

    const head = view.state.selection.main.head;
    const before = head > 0 ? view.state.doc.sliceString(head - 1, head) : '\n';
    const insertText = (/\s/.test(before) ? '' : ' ') + text;

    view.dispatch({ changes: { from: head, insert: insertText }, selection: { anchor: head + insertText.length }, scrollIntoView: true });
    view.focus();
}

/**
 * Writes whole lines: on the cursor's line if it is empty, otherwise after it.
 */
function insertLines(lines: string[]): void {
    if (!view) {
        return;
    }

    const line = view.state.doc.lineAt(view.state.selection.main.head);
    const blank = line.text.trim() === '';
    const text = (blank ? '' : '\n') + lines.join('\n');
    const from = blank ? line.from : line.to;

    view.dispatch({ changes: { from, to: line.to, insert: text }, selection: { anchor: from + text.length }, scrollIntoView: true });
    view.focus();
}

defineExpose({ insert, insertLines });
</script>

<template>
    <div ref="host" class="command-script-editor"></div>
</template>
