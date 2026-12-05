<?php

declare(strict_types=1);

namespace Inventory\Fs;

use Database\Rows;
use Database\RowValue;
use Inventory\SweepRefusedException;

/**
 * Writes one FS facts answer (Fs\SweepPayload) into fs_sweeps. The first
 * answer from a server also proves its ssh login, once, as the EC2 importer
 * does, so the FS standard's reachable step reads the same column.
 *
 * mg is the authority on servers: an answer from an alias mg has not been
 * told of is refused and nothing is written.
 */
final readonly class SweepImporter
{
    public function __construct(private \PDO $pdo)
    {
    }

    /**
     * @return array{fs_sweep_id: int, login_proven_now: bool}
     */
    public function import(SweepPayload $sweep, bool $dryRun = false): array
    {
        $this->pdo->beginTransaction();
        try {
            $result = $this->write($sweep);
            if ($dryRun) {
                $this->pdo->rollBack();
            } else {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return $result;
    }

    /**
     * @return array{fs_sweep_id: int, login_proven_now: bool}
     */
    private function write(SweepPayload $sweep): array
    {
        $found = $this->rows('SELECT ec2_server_id FROM ec2_servers WHERE ssh_alias = ?', [$sweep->sshAlias]);
        if ($found === []) {
            throw new SweepRefusedException(
                "no EC2 server has the alias {$sweep->sshAlias}; enter it with site.sh ec2-server-add"
            );
        }
        $serverId = RowValue::int($found[0], 'ec2_server_id');

        $this->run(
            'INSERT INTO fs_sweeps (ec2_server_id, answered_at_utc, facts_json) VALUES (?, ?, ?)',
            [$serverId, $sweep->answeredAtUtc, json_encode($sweep->facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)],
        );
        $sweepId = (int) $this->pdo->lastInsertId();

        $proven = $this->run(
            'UPDATE ec2_servers SET login_confirmed_on = CURDATE() WHERE ec2_server_id = ? AND login_confirmed_on IS NULL',
            [$serverId],
        )->rowCount() > 0;

        return ['fs_sweep_id' => $sweepId, 'login_proven_now' => $proven];
    }

    /**
     * @param list<int|string|null> $params
     */
    private function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    /**
     * @param list<int|string|null> $params
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        return Rows::all($this->run($sql, $params)->fetchAll(\PDO::FETCH_ASSOC));
    }
}
