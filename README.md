# Lolla 2027

Planner, roteiro, compras e docs da viagem pro Lollapalooza Brasil 2027.

Hospedado no Hostinger em https://lolla.agencianuv.com.br (PHP + MySQL).
O branch `hostinger` é gerado a partir da pasta `site/` e é o que o servidor clona:

    git subtree split --prefix site -b hostinger && git push -f origin hostinger

- `site/api.php`: login por senha, estado das páginas e documentos
- `site/setup.php`: configuração inicial, roda uma vez e cria `privado/config.php` (fora do Git)
- `site/privado/semente.enc`: dados iniciais cifrados; só decifra com a chave de configuração
