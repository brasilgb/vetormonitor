Implemente os ajustes abaixo no A1 Monitor da Infra. Trabalhe na pasta local do projeto Laravel já criada. O Monitor é um projeto independente e ainda não está em um repositório remoto. Use a estrutura e as dependências existentes. Esta entrega é local, com dados simulados.

1. Dashboard operacional

Após o login, abra o Dashboard. A raiz `/` deve continuar exibindo o login para visitantes e redirecionar usuários autenticados para o painel. Mantenha o acesso interno, sem cadastro público nem recuperação de senha.

Use Laravel, Inertia, React, Tailwind, Shadcn/UI e Lucide conforme a estrutura já instalada. Adote uma identidade visual azul e mantenha os números e alertas como foco do painel.

- Mostre indicadores de tenants monitorados, conexões ativas, tenants no limite e tentativas bloqueadas.
- Crie um gráfico de linha com a evolução das conexões ativas nos últimos sete dias.
- Crie um gráfico de barras horizontais com o uso de conexões por tenant. Exiba o valor atual e o limite de cada um, como `8 / 10`.
- Inclua uma tabela de tenants com nome, conexões ativas, limite, situação e horário da última atualização. Permita filtrar por situação e priorize na exibição os tenants com bloqueio.
- Use vermelho na linha do tenant quando houver tentativa bloqueada, acompanhado de um rótulo textual. Diferencie `No limite` de `Tentativa bloqueada`.
- Exiba nos gráficos legenda, unidades e valores acessíveis. Em telas menores, empilhe os gráficos e mantenha a tabela legível. Preveja estados de carregamento, lista vazia e falha no carregamento.

2. Simulação do limite de conexões

Centralize os dados de demonstração no backend e envie os dados ao painel via props do Inertia. Use o mesmo conjunto de dados para indicadores, gráficos e tabela.

- Configure um tenant de teste com limite de 10 conexões.
- Mostre o estado `No limite` ao atingir 10 de 10.
- Simule a tentativa da 11ª conexão pelo backend. Registre a recusa, mantenha as conexões ativas em 10 e mostre a linha em vermelho com o motivo do bloqueio.
- Permita validar o cenário na interface local, por meio de uma ação de simulação disponível apenas no ambiente de desenvolvimento. Ao bloquear a tentativa, atualize os indicadores e a tabela.
- Trate 10 como configuração do tenant de teste. Os limites comerciais serão definidos depois.

3. Navegação e menu do usuário

- Remova os links `Repository` e `Documentation` do layout, incluindo eventuais variantes da barra lateral, do rodapé e da navegação mobile.
- Coloque o menu do usuário no canto superior direito do cabeçalho, tanto no desktop quanto no mobile. Remova o acesso duplicado da barra lateral.
- Exiba avatar ou iniciais como acionador. No menu, mostre a identificação da conta e a ação `Sair`, reaproveitando a rota de logout. Inclua `Minha conta` se já houver uma tela funcional para ela.
- Garanta navegação por teclado e foco visível no menu.

4. Identidade visual

O ícone atual é antigo. Localize na cópia local do projeto ABrasilSistemas o ícone oficial azul com a letra `A`. Confira visualmente o arquivo antes de copiá-lo para o Monitor. Aplique-o no login, na marca do layout autenticado e no favicon. Use o mesmo ativo como origem para evitar versões divergentes. Caso a cópia local da ABrasilSistemas esteja inacessível, conclua os outros ajustes e informe que precisa do arquivo oficial para finalizar a troca.

5. Validação e entrega

- Execute `npm run build` e `php artisan test`.
- Confira o login, o dashboard em desktop e mobile, o menu no topo à direita, o logout, a remoção dos links do template e o novo favicon.
- Valide na interface a passagem de `10 / 10 · No limite` para `10 / 10 · Tentativa bloqueada` após simular a 11ª conexão. Confira se o indicador de bloqueios aumenta e a linha fica vermelha.
- Ao finalizar, liste os arquivos alterados, a origem do ícone usado e os resultados das verificações. Trabalhe apenas no ambiente local, sem publicar ou integrar serviços reais nesta etapa.
