// The command script grammar, as AdminCommandRunner::scriptLines() reads it:
// one artisan command per line, blank lines and `#` comments skipped, a
// leading `php artisan ` or `artisan ` dropped.

/** One command of a script, with its 1-based line number. */
export type ScriptLine = { line: number; text: string; command: string; arguments: string };

const ARTISAN_PREFIX = /^(?:php\s+)?artisan\s+/;

export function scriptLines(script: string): ScriptLine[] {
    return script.split(/\r\n|\r|\n/).flatMap((raw, index) => {
        const trimmed = raw.trim();

        if (trimmed === '' || trimmed.startsWith('#')) {
            return [];
        }

        const text = trimmed.replace(ARTISAN_PREFIX, '');
        const [, command = '', args = ''] = /^(\S+)\s*([\s\S]*)$/.exec(text) ?? [];

        return [{ line: index + 1, text, command, arguments: args.trim() }];
    });
}

/** Where the command name starts and ends on a line (after any `php artisan `), or null for a blank or comment line. */
export function commandSpan(lineText: string): { from: number; to: number; name: string } | null {
    const leading = lineText.length - lineText.trimStart().length;
    const rest = lineText.slice(leading);

    if (rest === '' || rest.startsWith('#')) {
        return null;
    }

    const prefix = ARTISAN_PREFIX.exec(rest)?.[0].length ?? 0;
    const name = /^\S*/.exec(rest.slice(prefix))?.[0] ?? '';

    return { from: leading + prefix, to: leading + prefix + name.length, name };
}

export function levenshtein(a: string, b: string): number {
    const previous = Array.from({ length: b.length + 1 }, (_, i) => i);

    for (let i = 1; i <= a.length; i++) {
        let diagonal = previous[0];
        previous[0] = i;

        for (let j = 1; j <= b.length; j++) {
            const above = previous[j];
            previous[j] = Math.min(previous[j] + 1, previous[j - 1] + 1, diagonal + (a[i - 1] === b[j - 1] ? 0 : 1));
            diagonal = above;
        }
    }

    return previous[b.length];
}

/** The closest name to a mistyped one, if it is close enough to be a typo. */
export function closest(word: string, names: string[]): string | null {
    let best: string | null = null;
    let bestDistance = Infinity;

    for (const name of names) {
        const distance = levenshtein(word, name);

        if (distance < bestDistance) {
            best = name;
            bestDistance = distance;
        }
    }

    return best !== null && bestDistance <= Math.max(2, Math.floor(word.length / 3)) ? best : null;
}

/** A script line's state in a run's output (command-runs/Show.vue). */
export type ScriptStepStatus = 'ok' | 'failed' | 'skipped' | 'running' | 'pending';

export type ScriptStep = { line: ScriptLine; status: ScriptStepStatus; output: string };

/**
 * Splits a script run's output into its lines: each ran under a
 * `$ artisan <line>` header, and the runner's `Stopped at line N` note names
 * the one that failed (the lines after it were skipped).
 */
export function scriptSteps(script: string, output: string, finished: boolean, succeeded: boolean): ScriptStep[] {
    const lines = scriptLines(script);
    const chunks = output.split(/^\$ artisan .*$/m).slice(1).map((chunk) => chunk.replace(/^\n/, '').replace(/\n+$/, ''));
    const stoppedAt = /\[runner\] Stopped at line (\d+)/.exec(output);
    const failedIndex = stoppedAt ? lines.findIndex((line) => line.line === Number(stoppedAt[1])) : -1;
    let headerless = '';

    // A line stopped before it started (the script ran out of time) has no
    // header: its notes end the previous line's output.
    if (failedIndex >= 0 && failedIndex >= chunks.length) {
        const previous = chunks.length - 1;
        const notes = previous >= 0 ? chunks[previous].indexOf('[runner] The script ran out of time') : -1;
        const source = previous >= 0 ? chunks[previous] : output;
        const start = notes >= 0 ? notes : source.indexOf('[runner]');

        headerless = start >= 0 ? source.slice(start) : '';

        if (previous >= 0 && start >= 0) {
            chunks[previous] = source.slice(0, start).trimEnd();
        }
    }

    return lines.map((line, index): ScriptStep => {
        let status: ScriptStepStatus;

        if (failedIndex >= 0) {
            status = index < failedIndex ? 'ok' : index === failedIndex ? 'failed' : 'skipped';
        } else if (finished) {
            status = succeeded ? 'ok' : index < chunks.length - 1 ? 'ok' : index === chunks.length - 1 ? 'failed' : 'skipped';
        } else {
            status = index < chunks.length - 1 ? 'ok' : index === chunks.length - 1 ? 'running' : 'pending';
        }

        return { line, status, output: chunks[index] ?? (index === failedIndex ? headerless : '') };
    });
}
