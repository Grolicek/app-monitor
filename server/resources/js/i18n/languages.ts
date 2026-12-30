import languages from '../../languages.json';

/** The code of a language. A new one is an entry in `languages.json` and a folder with its texts. */
export type Locale = keyof typeof languages;

export interface Language {
    code: Locale;
    name: string;
    format: string;
    readers: string[];
}

export const LANGUAGES: Language[] = Object.entries(languages).map(([code, language]) => ({
    code: code as Locale,
    ...language,
}));

export const LANGUAGE_OPTIONS = LANGUAGES.map(({ code, name }) => ({ value: code, label: name }));

export function isLocale(value: unknown): value is Locale {
    return typeof value === 'string' && Object.hasOwn(languages, value);
}

export function languageOf(locale: Locale): Language {
    return { code: locale, ...languages[locale] };
}

function matching(tag: string, known: Language[]): Language | undefined {
    const wanted = tag.toLowerCase();

    return [wanted, wanted.split('-')[0] ?? wanted]
        .flatMap((candidate) =>
            known.filter(({ code, readers }) => code.toLowerCase() === candidate || readers.includes(candidate)),
        )
        .at(0);
}

/** The first language somebody reads that exists here. */
export function bestLanguage(wanted: readonly string[], known: Language[] = LANGUAGES): Language | undefined {
    return wanted.map((tag) => matching(tag, known)).find((language) => language !== undefined);
}

/** A name of the language in the words of another one, such as "Slovak" for a reader of English. */
export function translatedName(code: string, reader: Locale): string {
    const { format } = languageOf(reader);
    const name = new Intl.DisplayNames([format], { type: 'language' }).of(code) ?? code;

    return name.charAt(0).toLocaleUpperCase(format) + name.slice(1);
}
