<?php

declare(strict_types=1);

namespace FullStackStudio\Content;

/**
 * A portal user who clicked "open the admin panel" in the FullStack Studio portal, as the Hub hands it to this site after
 * {@see ContentClient::redeemAdminSso()}. The token behind it worked once; this object is the whole answer.
 *
 * - `role`: the user's role in the customer's team: `owner`, `admin` or `member`. Decide yourself who may in (the README example only lets
 *   `owner` and `admin` in).
 * - `impersonatedBy`: the name of the FullStack Studio staff member when it is "log in as customer", else null.
 * - `redirectTo`: the panel URL set in the Hub (same origin as this site). Send the user there after logging them in.
 */
final class AdminSsoLogin
{
    public function __construct(
        public readonly string $userId,
        public readonly string $email,
        public readonly ?string $name,
        public readonly string $role,
        public readonly string $customerId,
        public readonly ?string $customerName,
        public readonly ?string $impersonatedBy,
        public readonly string $redirectTo,
        public readonly ?string $issuedAt = null,
    ) {
    }

    /**
     * Builds the login from the Hub's answer; anything that is not the documented shape is an `invalid_response`.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $user = $data['user'] ?? null;
        $customer = $data['customer'] ?? null;

        if (! is_array($user) || ! is_array($customer)
            || ! is_string($user['id'] ?? null) || ! is_string($user['email'] ?? null) || ! is_string($user['role'] ?? null)
            || ! is_string($customer['id'] ?? null) || ! is_string($data['redirectTo'] ?? null) || $data['redirectTo'] === '') {
            throw new ContentException(0, 'invalid_response', 'The Hub answered the admin panel login in an unexpected shape.');
        }

        return new self(
            userId: $user['id'],
            email: $user['email'],
            name: is_string($user['name'] ?? null) ? $user['name'] : null,
            role: $user['role'],
            customerId: $customer['id'],
            customerName: is_string($customer['name'] ?? null) ? $customer['name'] : null,
            impersonatedBy: is_string($data['impersonatedBy'] ?? null) ? $data['impersonatedBy'] : null,
            redirectTo: $data['redirectTo'],
            issuedAt: is_string($data['issuedAt'] ?? null) ? $data['issuedAt'] : null,
        );
    }

    /** `owner` or `admin` of the customer's team. */
    public function isManager(): bool
    {
        return in_array($this->role, ['owner', 'admin'], true);
    }

    /** True during "log in as customer" by FullStack Studio staff. */
    public function isImpersonated(): bool
    {
        return $this->impersonatedBy !== null;
    }
}
