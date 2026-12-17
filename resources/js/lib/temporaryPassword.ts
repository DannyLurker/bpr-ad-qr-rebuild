const UPPERCASE = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const LOWERCASE = 'abcdefghijkmnopqrstuvwxyz';
const DIGITS = '23456789';
const SYMBOLS = '!@#$%+-_';
const ALL_CHARACTERS = UPPERCASE + LOWERCASE + DIGITS + SYMBOLS;

function randomIndex(maximum: number): number {
    const limit = 256 - (256 % maximum);
    const value = new Uint8Array(1);

    do {
        crypto.getRandomValues(value);
    } while (value[0] >= limit);

    return value[0] % maximum;
}

export function generateTemporaryPassword(length = 16): string {
    if (!Number.isInteger(length) || length < 12) {
        throw new Error(
            'Temporary passwords must contain at least 12 characters.',
        );
    }

    const characters = [
        UPPERCASE[randomIndex(UPPERCASE.length)],
        LOWERCASE[randomIndex(LOWERCASE.length)],
        DIGITS[randomIndex(DIGITS.length)],
        SYMBOLS[randomIndex(SYMBOLS.length)],
    ];

    while (characters.length < length) {
        characters.push(ALL_CHARACTERS[randomIndex(ALL_CHARACTERS.length)]);
    }

    for (let index = characters.length - 1; index > 0; index -= 1) {
        const swapIndex = randomIndex(index + 1);
        [characters[index], characters[swapIndex]] = [
            characters[swapIndex],
            characters[index],
        ];
    }

    return characters.join('');
}
