// Pacote de testes de regressão da API (npm run test:regressao).
// Roda todos os testes (tests/Unit, tests/Feature e tests/Regressao) num banco simulado
// chamado "testing". Nunca roda no banco de produção: tests/CreatesApplication.php recusa
// qualquer banco que não seja local e com "test" no nome.
import { spawnSync } from 'node:child_process';

const php = process.env.PHP_BIN || 'php';
const extra = process.argv.slice(2);

console.log('\n=== Pacote de regressão da API do Fastbar ===');
console.log('Banco simulado: "testing" (apagado e recriado a cada teste). Produção não é tocada.\n');

const result = spawnSync(php, ['artisan', 'test', '--testsuite=Regressao', ...extra], {
    stdio: 'inherit',
    shell: process.platform === 'win32',
});

if (result.error) {
    console.error(`\nNão consegui rodar o PHP (${php}): ${result.error.message}`);
    console.error('Instale o PHP ou informe o caminho em PHP_BIN.');
    process.exit(1);
}

console.log(result.status === 0
    ? '\nRESULTADO: tudo certo, nenhum erro já corrigido voltou.'
    : '\nRESULTADO: há testes falhando. Não envie a alteração antes de corrigir.');
process.exit(result.status ?? 1);
