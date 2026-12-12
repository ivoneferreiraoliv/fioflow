# Guia técnico do Fio Flow

## Estrutura

O repositório contém um monólito Laravel com páginas Inertia. Os controladores em `app/Http/Controllers` validam os dados e resolvem a propriedade dos registros. Os modelos Eloquent ficam em `app/Models`, as migrations em `database/migrations` e as páginas Vue em `resources/js/Pages`.

Clientes podem ter várias encomendas. Uma encomenda reúne projetos, mas um projeto também pode ser pessoal. Projetos podem ter etapas, materiais, imagens privadas, contadores e sessões. A associação de material armazena a quantidade planejada, o consumo e os valores registrados na época. O catálogo conserva a referência por embalagem e a unidade de consumo.

## Regras que afetam manutenção

- **Progresso:** a quantidade de peças pertence ao projeto. O progresso divide a soma das unidades finalizadas pela soma das unidades previstas. A encomenda agrega os projetos considerados, sem os cancelados.
- **Histórico:** alterações no preço de referência do catálogo não recalculam associações anteriores. O sistema preserva os registros vinculados ao cancelar projetos ou encomendas. A exclusão definitiva de projeto exige ausência de histórico relevante.
- **Produção:** o tempo é armazenado em segundos. Uma conta pode ter uma sessão aberta por vez. Contadores e transições do cronômetro usam transações e bloqueios para preservar a consistência. Uma sessão pode apontar para uma etapa sem alterar seu progresso.
- **Precificação:** o servidor calcula os custos e arredonda valores monetários. Uma encomenda agrega os materiais e as sessões concluídas dos projetos considerados. O custo de consumo desconhecido fica fora do total até a quantidade ser informada. Zero identifica um consumo conhecido. Alterar um item na simulação não altera o projeto. As simulações guardam os itens e valores usados no cálculo.
- **Acesso:** rotas autenticadas verificam a propriedade dos registros. Imagens ficam em disco privado e são entregues por uma rota com verificação de acesso.
- **Prazos:** os alertas locais do dashboard são calculados a partir dos dados da conta. A janela de próximos prazos é de sete dias corridos.

## Operação local

O Compose monta o volume `fioflow_pgdata` para o PostgreSQL. O banco de desenvolvimento chama-se `fioflow`. O banco de testes `fioflow_testing` é separado e recriado pela suíte quando necessário. Para manter um ambiente de demonstração, use os dados fictícios do seeder local com senha definida em `.env`.

Verificações usuais: `php artisan test`, `vendor/bin/pint --test`, `npm run build`, `composer audit` e `npm audit`. O build executa `vue-tsc` antes da compilação. O projeto não possui um script de lint JavaScript independente.
