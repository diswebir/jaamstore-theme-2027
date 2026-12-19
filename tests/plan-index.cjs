// Structural guard only: scores are human judgements, not inferred from source matches.
const fs = require('node:fs');
const assert = require('node:assert/strict');
const report = fs.readFileSync('tests/plan-review.md', 'utf8');
const rows = [...report.matchAll(/^\|(\d\d\.\d\d)\|([^|]+)\|([^|]+)\|([\d.]+)\|$/gm)];
const files = fs
  .readdirSync('plan', { recursive: true })
  .filter((name) => /^\d\d-.+\/\d\d-.+\.md$/.test(name))
  .sort();
const ids = files.map((name) => name.slice(0, 2) + '.' + name.split('/')[1].slice(0, 2));
assert.deepEqual(
  rows.map((row) => row[1]),
  ids,
  'Each numbered plan needs one review in order',
);
let score = 0;
for (const [, key, source, test, value] of rows) {
  assert.ok(test.trim() && source.trim() && +value >= 0 && +value <= 10, key);
  for (const match of source.matchAll(/([\w/-]+\.(?:php|css|js|cjs)):(\d+)/g)) {
    const file = match[1].startsWith('tests/') ? match[1] : 'wp-content/themes/jaamstore/' + match[1];
    const lines = fs.readFileSync(file, 'utf8').split('\n');
    assert.ok(+match[2] > 0 && +match[2] <= lines.length, `${key}: ${match[0]}`);
  }
  score += Number(value);
}
console.log(
  `${files.length} plan entries mapped, documented mean ${(score / files.length).toFixed(2)}; not a behavioural pass`,
);
