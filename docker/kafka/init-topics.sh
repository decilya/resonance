#!/bin/bash
set -euo pipefail
until /opt/kafka/bin/kafka-topics.sh --bootstrap-server kafka:9092 --list >/dev/null 2>&1; do sleep 2; done
create_topic() {
  /opt/kafka/bin/kafka-topics.sh --bootstrap-server kafka:9092 \
    --create --if-not-exists --topic "$1" --partitions "$2" --replication-factor 1 \
    --config retention.ms="$3" --config min.insync.replicas=1 \
    --config unclean.leader.election.enable=false
}
create_topic vacancy.search.request 2 604800000
create_topic vacancy.parsed         3 604800000
create_topic vacancy.filtered     3 604800000
create_topic letter.generated     3 604800000
create_topic reply.sent           3 2592000000
create_topic message.received     2 2592000000
create_topic agent.events         2 7776000000
create_topic reply.send.retry     2 604800000
create_topic dlq.reply.send       1 7776000000
create_topic dlq.letter.generate  1 7776000000
echo "Топики созданы"
