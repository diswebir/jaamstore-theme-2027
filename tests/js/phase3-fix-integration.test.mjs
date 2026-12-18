// Phase-3 fix round 1 integration locks:
//  - architecture grep (ADR-031): route registration only in
//    Api/RestBootstrap, theme never touches catalog tables,
//    core module canon, service templates registered (T47).
//  - required CI job runs check:architecture.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { checkArchitecture } from '../../scripts/check-architecture.mjs';

const root = process.cwd();

describe('phase3 fix integration: architecture gate', () => {
  it('architecture grep is clean on the delivered tree', () => {
    expect(checkArchitecture(root)).toEqual([]);
  });

  it('required CI job runs check:architecture', () => {
    const workflow = readFileSync(
      join(root, '.github/workflows/plan-consistency.yml'), 'utf8');
    const runLines = workflow.split('\n').map((l) => l.trim());
    expect(runLines.filter(
      (l) => /^(run: )?npm run check:architecture$/.test(l),
    )).toHaveLength(1);
  });

  it('four service templates carry Template Name headers', () => {
    for (const name of ['template-faq.php', 'template-terms.php',
      'template-licenses.php', 'template-contact.php']) {
      const text = readFileSync(join(root,
        'wp-content/themes/jaamstore/page-templates', name), 'utf8');
      expect(text).toContain('Template Name:');
      expect(text).toContain('Template Post Type: page');
    }
  });
});
