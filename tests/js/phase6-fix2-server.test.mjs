// Phase 6 fix round 2, server item 19: PHP module direction
// guard — negative synthetic cycle + real-tree cleanliness.
import { describe, expect, it } from 'vitest';
import {
  checkArchitecture,
  moduleCycles,
  phpModuleEdges,
} from '../../scripts/check-architecture.mjs';
import { join, dirname } from 'node:path';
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

  it('architecture gate is clean on the real tree', () => {
    expect(checkArchitecture()).toEqual([]);
  });
});
