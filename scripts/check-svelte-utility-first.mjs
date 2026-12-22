import { existsSync, readFileSync } from 'node:fs';

const utilityOnlyFiles = [
  'src/lib/transaction-detail/TransactionDetail.svelte',
  'src/lib/ui/CopyableValue.svelte',
  'src/lib/workspace/AdminLayout.svelte',
];

for (const file of utilityOnlyFiles) {
  const source = readFileSync(file, 'utf8');
  if (/<style\b|\sstyle=/.test(source)) {
    throw new Error(`${file} must use Tailwind utilities, not inline or component CSS.`);
  }
}

const workspaceStyles = readFileSync('src/styles/admin-list.css', 'utf8');
const sharedStyles = readFileSync('src/styles/kiriof-component.css', 'utf8');
for (const component of ['button', 'card']) {
  if (existsSync(`src/lib/components/ui/${component}`)) {
    throw new Error(`Use native Woopify ${component} components instead of local adapters.`);
  }
}
if (/kiriof-detail-step-progress/.test(sharedStyles)) {
  throw new Error('Shipment progress must use the native Woopify Stepper animation.');
}

if (/\.kiriof-transaction-detail/.test(workspaceStyles)) {
  throw new Error(
    'Transaction detail layout must use Tailwind utilities, not admin-list.css selectors.',
  );
}
