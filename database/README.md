# Base de Dados Patudo

## Como ter os dados de teste

Tudo é **100% automático**. Zero comandos manuais para o banco de dados.

### Primeira configuração (após clonar o repositório)

```bash
# 1. Instalar dependências
composer install
npm install

# 2. Configurar o ambiente (se não tiveres .env)
cp .env.example .env
php artisan key:generate

# 3. Configurar os git hooks neste clone (cada colega faz isto uma vez)
bash scripts/setup-hooks.sh

# 4. Rodar a aplicação
npm run dev
php artisan serve
```

### Após `git pull` (atualizações futuras)

**Tudo é automático.** Só precisas de:

```bash
git pull origin main
npm run dev
php artisan serve
```

A configuração dos hooks é local ao clone: cada colega tem de executar `bash scripts/setup-hooks.sh` uma vez após clonar. Depois disso, os hooks atualizam a base de dados nos `git pull` em que o snapshot muda e aplicam migrations nos restantes.

## Como funciona o sistema automático

**Quando tu fazes `git push`:**
- O hook aplica primeiro as migrations pendentes e depois exporta o snapshot dos dados
- Um git hook exporta um snapshot dos dados de negócio (users, petsitters, animais, posts, serviços, reservas, avaliações, notificações, disponibilidades, favoritos, tickets de suporte, notas e fotos)
- Antes da exportação, sincroniza `is_petsitter` com o perfil aprovado; uma candidatura pendente nunca é aprovada automaticamente
- Os dados são guardados em `ExportedDataSeeder.php` e incluídos no push

Se a exportação gerar alterações, o hook cria um commit e cancela esse primeiro push: o Git já tinha preparado o commit antigo antes de executar o hook. Repete o mesmo comando `git push` para enviar o novo commit; até o repetires, os colegas ainda não recebem esse snapshot. Se os dados não mudaram, o push continua normalmente.

**Quando os colegas fazem `git pull`:**
- Se `ExportedDataSeeder.php` mudou, o git hook recria a base com `migrate:fresh --seed` para aplicar o snapshot completo, incluindo alterações e eliminações
- Se só chegaram alterações de código/migrations, aplica `migrate` sem apagar os dados locais
- Se a atualização falhar, o hook mostra o erro e termina com estado de falha em vez de anunciar sucesso
- Restaura apenas o snapshot exportado, preservando IDs e relações; registos removidos não voltam a aparecer como dados de demonstração
- Cria automaticamente o storage link para as fotos aparecerem
- Os colegas recebem tudo sem rodar nenhum comando manual

O export não inclui tabelas temporárias ou credenciais de autenticação, como sessões, tokens de acesso/reset e passkeys.

**Resumo:** Criaste uma conta, fizeste uma reserva, subiste uma foto? Faz `git push` e todos os colegas recebem tudo com `git pull`.

Para uma conta ser petsitter, tem de existir um perfil aprovado. Marcar apenas `is_petsitter` como `true` não cria os dados do perfil nem aprova uma candidatura; o fluxo mantém a conta como não-petsitter até existir um perfil aprovado.

## Dados de demonstração padrão

Estes dados só são criados quando ainda não existe `ExportedDataSeeder.php`. Quando existe um snapshot, o `DatabaseSeeder` usa apenas esse snapshot e não volta a criar os dados de demonstração apagados.

- **12 Users**: Admin, Test User, Miguel, 6 Petsitters (Sofia, Tiago, João, Inês, Maria, Rui) e 3 Clientes (Ana, Pedro, Carla)
- **7 Petsitters**: Perfis completos com biografia, experiência, preço, localização e avaliações
- **10 Animais**: Pets associados a cada user
- **15 Posts**: Posts de exemplo dos petsitters
- **7 Bookings**: Reservas completadas com preços
- **7 Reviews**: Avaliações com estrelas e comentários

## Credenciais de Teste

| Tipo | Email | Password |
|------|-------|----------|
| **Admin** | `admin@admin.com` | `admin1234` |
| Teste | `test@example.com` | `password` |
| Sofia (Petsitter) | `sofia@patudo.test` | `password` |
| Tiago (Petsitter) | `tiago@patudo.test` | `password` |
| João (Petsitter) | `joao@patudo.test` | `password` |
| Inês (Petsitter) | `ines@patudo.test` | `password` |
| Maria (Petsitter) | `maria@patudo.test` | `password` |
| Rui (Petsitter) | `rui@patudo.test` | `password` |
| Miguel | `miguel@gmail.com` | `password` |
| Ana (Cliente) | `client1@patudo.test` | `password` |
| Pedro (Cliente) | `client2@patudo.test` | `password` |
| Carla (Cliente) | `client3@patudo.test` | `password` |

## Comandos úteis

- `php artisan migrate:fresh --seed` — Resetar tudo e recomeçar do zero
- `php artisan db:seed` — Adicionar dados de teste sem apagar o que já existe
- `php artisan db:export` — Exportar manualmente todos os dados para o seeder
- `php artisan storage:link` — Criar symlink para as fotos aparecerem

## Importante

- **Nunca** versiones `database/database.sqlite` no Git — está no `.gitignore`
- Tudo é automático: git push exporta os dados, git pull atualiza o banco de dados e o storage link
- Zero comandos manuais necessários após `git pull`
- `npm run dev` e `php artisan serve` são os únicos comandos para rodar a aplicação
