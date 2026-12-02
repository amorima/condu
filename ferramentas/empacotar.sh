#!/usr/bin/env bash
# Cria o ZIP do plugin para carregar no WordPress (Plugins › Adicionar novo ›
# Carregar plugin). Dentro do ZIP a pasta chama-se sempre condu/, por isso o
# WordPress reconhece o plugin já instalado e oferece «Substituir a atual pelo
# carregado», em vez de instalar uma segunda cópia ao lado.
#
# Uso, na raiz do repositório (Git Bash no Windows):
#   ferramentas/empacotar.sh           # a partir do último commit (HEAD)
#   ferramentas/empacotar.sh v0.6.1    # a partir de uma tag
#
# O ZIP sai do Git (git archive): só leva o que está no commit, sem as
# alterações por gravar, e deixa de fora o que o .gitattributes marca com
# export-ignore (CLAUDE.md, ferramentas/, .github/, ficheiros do Git).
set -euo pipefail

cd "$(dirname "$0")/.."
ref="${1:-HEAD}"

versao=$(git show "${ref}:condu.php" | sed -n "s/^define( 'CONDU_VERSION', '\([^']*\)' );.*/\1/p")
if [ -z "$versao" ]; then
	echo "Não encontrei CONDU_VERSION em ${ref}:condu.php." >&2
	exit 1
fi

if [ "$ref" = "HEAD" ] && ! git diff --quiet HEAD --; then
	echo "Aviso: há alterações por gravar. O ZIP leva só o que está no último commit." >&2
fi

mkdir -p dist
saida="dist/condu-${versao}.zip"
git archive --format=zip --prefix=condu/ -o "$saida" "$ref"
echo "$saida"
