// Phase 6 fix round 2, server item 19: PHP module direction
// guard — negative synthetic cycle + real-tree cleanliness.
import { describe, expect, it } from 'vitest';
import {
  checkArchitecture,
  moduleCycles,
  phpModuleEdges,
} from '../../scripts/check-architecture.mjs';
import { join, dirname } from 'node:path';
import { mkdtempSync, mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');

describe('php module direction guard', () => {
  it('detects a synthetic cycle in the phase-6 subgraph', () => {
    const edges = new Map([
      ['Session', new Set(['Api'])],
      ['Api', new Set(['Session'])],
      ['Orders', new Set(['Notifications'])],
      ['Notifications', new Set(['Orders'])],
    ]);
    const cycles = moduleCycles(
      edges, ['Session', 'Api', 'Orders', 'Notifications']);
    expect(cycles.length).toBeGreaterThanOrEqual(2);
  });

  it('real tree: no phase-6 back-edges, subgraph acyclic', () => {
    const edges = phpModuleEdges(
      join(root, 'wp-content/plugins/jaamstore-core/src'));
    expect(edges.get('Session').has('Api')).toBe(false);
    expect(edges.get('Orders').has('Notifications')).toBe(false);
    expect(edges.get('Orders').has('Api')).toBe(false);
    expect(moduleCycles(
      edges, ['Session', 'Api', 'Orders', 'Notifications']))
      .toEqual([]);
  });

  // fix3 #11: parser-level negative — each dependency form
  // the old regex missed must produce the Session->Api edge.
  it('parser sees use-namespace, grouped use and string forms', () => {
    const forms = [
      'use JaamStoreCore\\Api;',
      'use JaamStoreCore\\{Api\\RestGuard};',
      "class_exists('JaamStoreCore\\\\Api\\\\RestGuard')",
      'use JaamStoreCore\\Api\\RestGuard;',
    ];
    for (const form of forms) {
      const src = mkdtempSync(join(tmpdir(), 'jaam-arch-'));
      mkdirSync(join(src, 'Session'));
      mkdirSync(join(src, 'Api'));
      writeFileSync(join(src, 'Session', 'Bad.php'),
        `<?php\nnamespace JaamStoreCore\\Session;\n${form}\n`);
      const edges = phpModuleEdges(src);
      expect(edges.get('Session').has('Api'), form).toBe(true);
      expect(moduleCycles(
        new Map([['Session', edges.get('Session')],
          ['Api', new Set(['Session'])]]),
        ['Session', 'Api']).length).toBeGreaterThan(0);
    }
  });

  it('architecture gate is clean on the real tree', () => {
    expect(checkArchitecture()).toEqual([]);
  });
});
