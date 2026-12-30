const ORDER: Intl.LDMLPluralRule[] = ['zero', 'one', 'two', 'few', 'many', 'other'];
const SAMPLE = Array.from({ length: 201 }, (_, amount) => amount);

/** The forms that whole numbers need in a language, in the order in which its texts list them. */
export function pluralForms(tag: string): Intl.LDMLPluralRule[] {
    const rules = new Intl.PluralRules(tag);
    const used = new Set(SAMPLE.map((amount) => rules.select(amount)));

    return ORDER.filter((form) => used.has(form));
}

export function pluralRule(tag: string): (amount: number, choices: number) => number {
    const rules = new Intl.PluralRules(tag);
    const forms = pluralForms(tag);

    return (amount, choices) => {
        const position = forms.indexOf(rules.select(Math.abs(amount)));

        return position === -1 ? choices - 1 : Math.min(position, choices - 1);
    };
}
