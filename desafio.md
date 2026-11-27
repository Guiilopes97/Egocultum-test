Uma app de alertas meteorológicos. O browser obtém a localização, com autorização
do utilizador, e a app mostra a previsão dos próximos dias e os alertas que ela gera:
geada, chuva forte e seca.
A previsão vem da Open-Meteo, uma API pública, gratuita para uso não comercial e
sem chave nem registo. Exemplo de pedido:
https://api.open-meteo.com/v1/forecast?latitude=38.71&longitude=-
9.14&daily=temperature_2m_min,temperature_2m_max,precipitation_sum&timezone
=Europe/Lisbon&forecast_days=10
Requisitos
1. Cliente em React. Pede a localização ao browser e mostra a previsão dos
próximos dias e os alertas. Não é fundamental usar React, se estimar que vai
demorar demasiado tempo, use outra framework (ou até nenhuma).
2. Se o utilizador recusar a autorização, ou o browser não a conseguir obter, a app
deixa escrever as coordenadas à mão.
3. Servidor em Node.js ou PHP, com uma API que vai chamar o Open-Meteo. O
browser nunca chama a Open-Meteo diretamente.
4. Cache: pedidos para a mesma localização não chegam à Open-Meteo mais do
que uma vez por hora. O que conta como “a mesma localização” fica ao seu
critério. Explique a escolha no README.
5. Falhas da API: se a Open-Meteo não responder, a app continua a funcionar e
explica o que se passa.
6. As regras dos alertas correm no servidor e têm testes automáticos.
7. Convém também fazer a atribuição, como pede a licença da API: a página deve
mostrar “Dados meteorológicos: Open-Meteo.com”.
Regras dos alertas
As regras aplicam-se aos valores diários da previsão.
Alerta Regra Variável da Open-Meteo
Geada
Temperatura mínima igual ou
inferior a 0 °C. Um alerta por dia.
temperature_2m_min
Chuva forte
Precipitação igual ou superior a 20
mm. Um alerta por dia.
precipitation_sum
Seca
5 ou mais dias seguidos com
precipitação inferior a 1 mm. Um
alerta por período, com o primeiro e
o último dia.
precipitation_sum
Atenção. No caso de a API devolver null num dia, a app não deve mostrar erros. Um
valor em falta nunca gera alerta e, na seca, interrompe o período.
Comando de verificação. Inclua um comando que lê o ficheiro exemplo.json enviado
em anexo e imprime os alertas. O ficheiro tem o formato da resposta da Open-Meteo,
com dados fictícios. Grave-o como exemplo.json no repositório.
Extra (opcional)
Só se sobrar tempo, guardar locais favoritos numa base de dados, para os consultar
mais tarde.
Entrega
Deve enviar um link para um repositório git (GitHub, GitLab ou outro; se for privado,
garanta o nosso acesso). O repositório deve ter:
• Commits ao longo do trabalho, não um só no fim.
• README.md com: como pôr a app a correr (3 comandos ou menos), como
correr os testes, como correr o comando do exemplo, as decisões principais e o
que faria a seguir com mais tempo.
• Nota sobre uso de IA, no README: que ferramentas usou, para quê, e um
exemplo de sugestão que rejeitou ou corrigiu. Usar muito a IA não penaliza, mas
ser vago sobre isso, sim.