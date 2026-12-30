# Languages

The interface, the mails and the messages speak every language of the list in `server/resources/languages.json`. Each person chooses under Account, Language. A guest chooses below the sign in form, and a browser that asks for a known language gets it without a choice.

## Add a language

1. Add an entry to `server/resources/languages.json`.

    ```json
    "de": { "name": "Deutsch", "format": "de-DE", "readers": [] }
    ```

    - The key is the code of the language and has 5 characters at most, such as `de` or `pt-BR`.
    - `name` is the name in the language itself.
    - `format` decides how dates, times and numbers look.
    - `readers` lists codes of close languages in lowercase. Their readers get this one when their own is missing.

2. Copy the folder `server/resources/js/i18n/en` to `server/resources/js/i18n/de` and translate `index.ts` and `system.ts`. Give both the type that the files of `sk` have, so a missing text stops the build.
3. Copy the folder `server/lang/en` to `server/lang/de` and translate it. `problems.php` also holds the decimal mark and the shape of a percentage.
4. Copy `server/lang/sk.json` to `server/lang/de.json` and translate the values. The keys are the English sentences of the code and stay.
5. Run the tests of the server and of the interface.

Every choice of a language picks up the new entry by itself. The tests compare each language of the list with English. They find a missing text, a lost placeholder and a wrong number of plural forms.

## Plural forms

Forms are separated by ` | `. The interface takes their number from the language. English has two forms, for 1 and for the rest. Slovak has three, for 1, for 2 to 4 and for the rest.

## Limits

The layout runs from left to right, so Arabic or Hebrew need work on the styles first.
