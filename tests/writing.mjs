// The preview reads texts like the game gets them. Run: node tests/writing.mjs
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { fill, isLong, letters, pieces, plain, rows, tidy, typed, written } from '../src/writing.ts';

const { fill: fills, pieces: all } = JSON.parse(readFileSync(new URL('writing.json', import.meta.url), 'utf8'));
for (const [text, values, want] of fills) assert.equal(fill(text, values), want, text);
for (const [text, want] of all) assert.deepEqual(pieces(text), want, text);
assert.deepEqual(rows('§aone\ntwo\nthree', 2), [[{ text: 'one', colour: '#55ff55' }], [{ text: 'two', colour: '#55ff55' }]]);
assert.equal(isLong('§a§l'.repeat(30) + 'x'), false);
// The coloured field: to letters and back, the game sees the same, and typing keeps the colours beside it.
let more = 0;
const shown = (text) => letters(text).filter((one) => one.sign.trim()).map((one) => [one.sign, JSON.stringify(Object.entries(one.look).sort())]);
for (const text of [...all.map(([one]) => one), '§f§l{name}\n§7Off.[[ §aBack at {next_start}.]]', '§aA§lB§oC§rD', '§a§l§nA B§cC', '§m a b ', 'مرحبًا §cأحمر\n§#123456👍🏽 x']) {
    assert.deepEqual(shown(tidy(text)), shown(text), text);
    assert.equal(plain(tidy(text)), plain(text), text);
    assert.equal(tidy(tidy(text)), tidy(text), text);
    more += 3;
}
const type = (from, to, look) => written(typed(letters(from), to, look));
assert.equal(type('§aGo §cred', 'Go on red'), '§aGo on §cred');
assert.equal(type('§aGo §cred', 'Go redder'), '§aGo §credder');
assert.equal(type('§aGo §cred', 'Go '), '§aGo ');
assert.equal(type('', 'Hi'), 'Hi');
assert.equal(type('§aGo', 'Go!', { colour: '#ff5555' }), '§aGo§c!');
assert.equal(type('§aGreen', ''), '');
more += 6;
console.log(`${fills.length + all.length + 2 + more} right`);
