<?php

declare(strict_types=1);

namespace Inbox;

/**
 * The inbox_visibility table: which actor may read or send to which other
 * actor's inbox. A row whose inbox_peer_aiu_id is NULL covers every actor of
 * the owner's account; with can_read = 1 it makes its owner a supervisor.
 * Sending to another account's actor takes a row that names that actor.
 */
class Visibility
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Whether an actor may read every inbox, which is what lets it manage
     * agents.
     */
    public function isSupervisor(int $aiu_id): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM inbox_visibility
             WHERE inbox_user_aiu_id = ? AND inbox_peer_aiu_id IS NULL AND can_read = 1"
        );
        $stmt->execute([$aiu_id]);
        return $stmt->fetch() !== false;
    }

    /**
     * The peers whose inbox an actor may read, as aiu_ids. A null among them
     * is the all-actors row: the actor is a supervisor and reads everything.
     *
     * @return list<int|null>
     */
    public function readablePeers(int $aiu_id): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT inbox_peer_aiu_id FROM inbox_visibility
             WHERE inbox_user_aiu_id = ? AND can_read = 1"
        );
        $stmt->execute([$aiu_id]);
        $peers = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $peer) {
            $peers[] = $peer === null ? null : \Field::toInt($peer);
        }
        return $peers;
    }

    /**
     * Whether an actor may send to a peer: the first row found for that peer
     * or for all actors must have can_send set. The all-actors row counts
     * only for a peer in the actor's own account.
     */
    public function canSendTo(int $aiu_id, int $peer_aiu_id): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT can_send FROM inbox_visibility
             WHERE inbox_user_aiu_id = ?
             AND (inbox_peer_aiu_id = ?
                  OR (inbox_peer_aiu_id IS NULL AND EXISTS (
                      SELECT 1 FROM agent_inbox_user me
                      JOIN agent_inbox_user peer ON peer.user_id = me.user_id
                      WHERE me.aiu_id = ? AND peer.aiu_id = ?)))"
        );
        $stmt->execute([$aiu_id, $peer_aiu_id, $aiu_id, $peer_aiu_id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return \Field::int($row, 'can_send') !== 0;
    }

    /**
     * Lets a new actor read its own messages.
     */
    public function addOwnRow(int $aiu_id): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO inbox_visibility (inbox_user_aiu_id, inbox_peer_aiu_id, can_read, can_send) VALUES (?, ?, 1, 0)"
        );
        $stmt->execute([$aiu_id, $aiu_id]);
    }

    /**
     * Lets an actor send to a peer, without reading the peer's inbox.
     */
    public function addSendRow(int $aiu_id, int $peer_aiu_id): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO inbox_visibility (inbox_user_aiu_id, inbox_peer_aiu_id, can_read, can_send) VALUES (?, ?, 0, 1)"
        );
        $stmt->execute([$aiu_id, $peer_aiu_id]);
    }

    /**
     * Whether a row exists from an actor to a peer, in that direction.
     */
    public function hasRow(int $aiu_id, int $peer_aiu_id): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM inbox_visibility WHERE inbox_user_aiu_id = ? AND inbox_peer_aiu_id = ?"
        );
        $stmt->execute([$aiu_id, $peer_aiu_id]);
        return $stmt->fetch() !== false;
    }

    /**
     * Sets the two bits of the row from an actor to a peer.
     */
    public function updateRow(int $aiu_id, int $peer_aiu_id, int $can_read, int $can_send): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE inbox_visibility SET can_read = ?, can_send = ?
             WHERE inbox_user_aiu_id = ? AND inbox_peer_aiu_id = ?"
        );
        $stmt->execute([$can_read, $can_send, $aiu_id, $peer_aiu_id]);
    }

    /**
     * Adds a row from an actor to a peer with its two bits.
     */
    public function addRow(int $aiu_id, int $peer_aiu_id, int $can_read, int $can_send): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO inbox_visibility (inbox_user_aiu_id, inbox_peer_aiu_id, can_read, can_send)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$aiu_id, $peer_aiu_id, $can_read, $can_send]);
    }
}
