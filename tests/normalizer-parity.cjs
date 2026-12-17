const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const root = 'wp-content/themes/jaamstore';
const cases = [
  '', 'يكى', 'كیف', 'نیم‌فاصله', '۱۲۳٤٥٦', 'آیفون', 'iphone', 'آی فون ۱۷پرو', 'i Phone17',
  'سامسونگ', 'samsung', 'هواووی', 'huawei', 'مک بوک', 'MACBOOK', 'مک‌بوک M3', 'شـیائومی',
  'ایرپاد', 'ایر پاد', 'AirPods', 'اس ۲۵', 'ای۵۶', 'ایکس ۷', 'هندزفری', 'هدفون', 'ساعت هوشمند',
  'پاوربانک', 'انر', 'انرژی', 'اَپِل', 'Galaxy-S24 ULTRA', 'گوشی📱۲۵۶GB', 'واچ', 'هواوی', '۱۲۳٫۴',
];
const context = { document: {addEventListener(){}, querySelectorAll(){return [];}} };
vm.runInNewContext(readFileSync(`${root}/assets/js/main.js`, 'utf8').replaceAll('export function', 'function'), context);
const input = Buffer.from(JSON.stringify(cases)).toString('base64');
const php = `require '${root}/inc/Catalog/Normalizer.php';
  echo json_encode(array_map([JaamStore\\Catalog\\Normalizer::class,'search'],json_decode(base64_decode('${input}'))));`;
const expected = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', php], {encoding:'utf8'}));
cases.forEach((text, i) => assert.equal(context.normalizeSearch(text), expected[i], text));
console.log(`${cases.length} normalization checks passed`);
