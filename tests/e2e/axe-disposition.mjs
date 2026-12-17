// Axe moderate/minor disposition mechanism (audit r3 UX §5, canon
// 01/02 §4.2.1.1): serious/critical always fail. Moderate/minor used to
// be silently ignored; now every one must either be fixed or carry a
// tracked allowlist entry with a named owner and an expiry date.
// An entry without owner/expiry, an expired entry, an unmatched
// violation, and a stale entry that no longer matches any violation
// (ratchet: remove it) all fail the gate spec.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ALLOWLIST_PATH = join(dirname(fileURLToPath(import.meta.url)), 'axe-allowlist.json');

export function loadAxeAllowlist(path = ALLOWLIST_PATH) {
  const parsed = JSON.parse(readFileSync(path, 'utf8'));
  if (!Array.isArray(parsed.entries)) {
    throw new Error('axe-allowlist.json: "entries" must be an array');
  }
  return parsed.entries;
}

/**
 * Suite-level disposition tracker (audit r4 UX §5): the stale-entry
 * ratchet must judge the WHOLE suite, not one test — an entry whose
 * violation only appears at one width/template was "stale" (red) in
 * every other test. check() records usage across all axe tests;
 * finish() (called once, in the last spec test) reports entries that
 * matched nothing anywhere. The axe spec runs serially so one worker
 * owns the tracker.
 */
export function createDispositionTracker(entries, today) {
  const used = new Set();
  const entryFailures = [];
  for (const [index, entry] of entries.entries()) {
    if (!entry.rule || !entry.owner || !entry.reason
        || !/^\d{4}-\d{2}-\d{2}$/.test(entry.expires || '')) {
      entryFailures.push(`axe allowlist entry ${index} (${entry.rule || '?'}): `
        + 'rule, owner, reason and expires (YYYY-MM-DD) are all required');
      continue;
    }
    if (entry.expires < today) {
      entryFailures.push(`axe allowlist entry ${entry.rule} expired ${entry.expires} `
        + `(owner ${entry.owner}): fix the violation or renew with a new date`);
    }
  }
  return {
    check(violations) {
      const failures = [];
      for (const violation of violations) {
        if (['serious', 'critical'].includes(violation.impact)) {
          failures.push(`axe ${violation.id} (${violation.impact}): `
            + violation.nodes.map((n) => n.target.join(' ')).join(', '));
          continue;
        }
        for (const node of violation.nodes) {
          const target = node.target.join(' ');
          const match = entries.findIndex((entry) => entry.rule === violation.id
            && (!entry.target || entry.target === target)
            && entry.owner && entry.expires >= today);
          if (match === -1) {
            failures.push(`axe ${violation.id} (${violation.impact}) at ${target}: `
              + 'no owner+expiry disposition in tests/e2e/axe-allowlist.json');
          } else {
            used.add(match);
          }
        }
      }
      return failures;
    },
    finish() {
      const failures = [...entryFailures];
      for (const [index, entry] of entries.entries()) {
        if (entry.rule && entry.owner && entry.expires >= today && !used.has(index)) {
          failures.push(`axe allowlist entry ${entry.rule} (owner ${entry.owner}) `
            + 'matches no violation in the whole axe suite: remove the stale entry');
        }
      }
      return failures;
    },
  };
}

/**
 * Single-shot form (unit tests / one-page checks): stale judged
 * against just these violations.
 * @param {Array<{id:string, impact:string, nodes:Array<{target:string[]}>}>} violations
 * @param {Array<{rule:string, target?:string, owner:string, expires:string, reason:string}>} entries
 * @param {string} today ISO date (YYYY-MM-DD)
 * @returns {string[]} failure messages; empty = disposition complete
 */
export function dispositionFailures(violations, entries, today) {
  const tracker = createDispositionTracker(entries, today);
  return [...tracker.check(violations), ...tracker.finish()];
}
