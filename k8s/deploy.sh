#!/bin/bash
# Deploys the hybrid cloud-native app on k3s.
# Works with or without number prefixes in the file names
# (e.g. "00-namespace.yaml" or just "namespace.yaml").
#
# Run on the k3s MASTER node from the repo root (the folder that contains
# expense-tracking/, inventory-management/, library-management/):
#   cd /home/sajjad/hcna
#   bash k8s/deploy.sh
set -e
K="sudo kubectl"
DIR="$(cd "$(dirname "$0")" && pwd)"     # folder where the yaml files are

# Find a yaml file by a keyword in its name, ignoring any prefix
find_file() {
  local f
  f=$(ls "$DIR"/*"$1"*.yaml 2>/dev/null | head -n 1)
  if [ -z "$f" ]; then
    echo "ERROR: no yaml file with '$1' in its name found in $DIR" >&2
    exit 1
  fi
  echo "$f"
}

# Check the SQL files exist before starting
for sql in expense-tracking inventory-management library-management; do
  if [ ! -f "$sql/database.sql" ]; then
    echo "ERROR: $sql/database.sql not found. Run this script from the repo root." >&2
    exit 1
  fi
done

echo ">> Creating namespace"
$K apply -f "$(find_file namespace)"

echo ">> Creating database init-script ConfigMaps"
$K -n hybrid-app create configmap expense-sql   --from-file=01.sql=expense-tracking/database.sql      --dry-run=client -o yaml | $K apply -f -
$K -n hybrid-app create configmap inventory-sql --from-file=01.sql=inventory-management/database.sql  --dry-run=client -o yaml | $K apply -f -
$K -n hybrid-app create configmap library-sql   --from-file=01.sql=library-management/database.sql    --dry-run=client -o yaml | $K apply -f -

echo ">> Applying ConfigMaps"
$K apply -f "$(find_file configmaps)"

echo ">> Deploying apps and databases"
$K apply -f "$(find_file expense-tracking)"
$K apply -f "$(find_file inventory-management)"
$K apply -f "$(find_file library-management)"
$K apply -f "$(find_file student-info-system)"

echo ">> Deploying nginx"
$K apply -f "$(find_file nginx)"

echo ">> Applying Ingress"
$K apply -f "$(find_file ingress)"

echo
echo "Done. Watch the pods with:"
echo "  sudo kubectl -n hybrid-app get pods -o wide -w"
echo "Then open http://<node-ip>:30080/"
