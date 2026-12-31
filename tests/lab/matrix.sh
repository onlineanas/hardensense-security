#!/bin/bash
# Runs the integration tests on 13 fresh sites, five at a time. Results go to dist/test-logs.
cd "$(dirname "$0")"; export LOGS=$PWD/../../dist/test-logs; mkdir -p $LOGS; rm -f $LOGS/*
one(){ ./site.sh $1 $2 $3 $4 $5 >$LOGS/$1.log 2>&1 && python3 ../integration/run.py $1 $4 $5 >>$LOGS/$1.log 2>&1; ./site.sh $1 $2 $3 $4 $5 >>$LOGS/$1.log 2>&1 && python3 ../integration/hardening.py $1 $4 $5 >>$LOGS/$1.log 2>&1; docker rm -f $1 >/dev/null 2>&1; }
export -f one
P=wordpress:6.1-php7.4-apache
cat <<L | xargs -P 5 -L 1 bash -c 'one "$@"' _
m72p83 7.2 wordpress:7.2-php8.3-apache 8111
m62p74 6.2.16 $P 8112
m72p86 7.2 wordpress:7.2-php8.6-apache 8113
m72p74 7.2 $P 8114
n72p83 7.2 wordpress:7.2-php8.3-apache 8115 multisite
m70p74 7.0.9 $P 8116
m70p85 7.0.9 wordpress:7.2-php8.5-apache 8117
m69p74 6.9.12 $P 8118
m69p84 6.9.12 wordpress:7.2-php8.4-apache 8119
m66p74 6.6.12 $P 8120
m66p83 6.6.12 wordpress:7.2-php8.3-apache 8121
m62p82 6.2.16 wordpress:7.2-php8.2-apache 8122
n62p74 6.2.16 $P 8123 multisite
L
grep -c ^PASS $LOGS/*.log; ! grep ^FAIL $LOGS/*.log
