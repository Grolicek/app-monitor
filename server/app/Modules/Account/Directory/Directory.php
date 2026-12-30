<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use App\Core\Enums\MemberRole;
use Closure;
use Illuminate\Validation\ValidationException;
use LdapRecord\Connection;
use LdapRecord\LdapInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Questions to the directory of the company. Every value of a person is escaped before it enters a filter.
 */
final class Directory
{
    private const int LONGEST_LOGIN = 255;

    private const int IDS_PER_QUESTION = 50;

    /** The answers of a server that understood the password and refused the person. */
    private const array REFUSALS = [19, 32, 48, 49, 50, 53];

    private const string NESTED_MEMBER_RULE = '1.2.840.113556.1.4.1941';

    private ?Connection $connection = null;

    private readonly EntryReader $entries;

    public function __construct(private readonly DirectoryConnector $connector, private readonly DirectorySettings $settings)
    {
        $this->entries = new EntryReader($settings);
    }

    public function isEnabled(): bool
    {
        return $this->settings->isEnabled;
    }

    /**
     * The person with this user name or address, or null when nobody or more than one person has it.
     *
     * @throws DirectoryException
     */
    public function find(string $login): ?DirectoryPerson
    {
        $login = trim($login);

        if ($login === '' || mb_strlen($login) > self::LONGEST_LOGIN) {
            return null;
        }

        $value = $this->escape($login);
        $byUsername = "({$this->settings->usernameAttribute}={$value})";
        $filter = str_contains($login, '@') ? "(|{$byUsername}({$this->settings->emailAttribute}={$value}))" : $byUsername;
        $people = $this->people($filter, limit: 2);

        return count($people) === 1 ? $people[0] : null;
    }

    /**
     * The person an owner chose, who has to exist and needs an address.
     *
     * @throws ValidationException
     */
    public function expect(string $username): DirectoryPerson
    {
        try {
            $person = $this->find($username);
        } catch (DirectoryException $exception) {
            throw ValidationException::withMessages(['username' => $exception->getMessage()]);
        }

        $fault = match (true) {
            $person === null => __('The directory has nobody with this user name.'),
            $person->isDisabled => __('This person is disabled in the directory.'),
            $person->email === null => __('This person has no email address in the directory.'),
            default => null,
        };

        if ($fault !== null) {
            throw ValidationException::withMessages(['username' => $fault]);
        }

        return $person;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, DirectoryPerson> The people that still exist, by their id.
     *
     * @throws DirectoryException
     */
    public function findMany(array $ids): array
    {
        $found = [];

        foreach (array_chunk($ids, self::IDS_PER_QUESTION) as $chunk) {
            $conditions = array_map(fn (string $id): string => "({$this->settings->idAttribute}={$this->entries->idForFilter($id)})", $chunk);

            foreach ($this->people('(|'.implode('', $conditions).')') as $person) {
                $found[$person->id] = $person;
            }
        }

        return $found;
    }

    /**
     * @return list<DirectoryPerson>
     *
     * @throws DirectoryException
     */
    public function search(string $text, int $limit): array
    {
        $value = $this->escape(mb_substr(trim($text), 0, self::LONGEST_LOGIN));
        $conditions = array_map(
            fn (string $attribute): string => "({$attribute}=*{$value}*)",
            array_unique([$this->settings->usernameAttribute, $this->settings->nameAttribute, $this->settings->emailAttribute]),
        );
        $people = array_filter($this->people('(|'.implode('', $conditions).')', $limit), fn (DirectoryPerson $person): bool => ! $person->isDisabled);

        return array_slice(array_values($people), 0, $limit);
    }

    /**
     * Whether the filter for people leads to anybody at all.
     *
     * @throws DirectoryException
     */
    public function hasPeople(): bool
    {
        return $this->sample(1) !== [];
    }

    /**
     * @return list<DirectoryPerson>
     *
     * @throws DirectoryException
     */
    public function sample(int $limit): array
    {
        return array_slice($this->people("({$this->settings->idAttribute}=*)", $limit), 0, $limit);
    }

    /**
     * @throws DirectoryException
     */
    public function signIn(string $login, #[SensitiveParameter] string $password): ?DirectoryPerson
    {
        $person = $this->canBeTried($password) ? $this->find($login) : null;

        return $person !== null && ! $person->isDisabled && $this->accepts($person, $password) ? $person : null;
    }

    /**
     * @throws DirectoryException
     */
    public function verify(string $id, #[SensitiveParameter] string $password): bool
    {
        $person = $this->canBeTried($password) ? $this->findMany([$id])[$id] ?? null : null;

        return $person !== null && ! $person->isDisabled && $this->accepts($person, $password);
    }

    /**
     * The role of the first listed group that holds the person, otherwise the default role.
     *
     * @throws DirectoryException
     */
    public function roleOf(DirectoryPerson $person): ?MemberRole
    {
        $own = array_map($this->comparableName(...), $person->groups);

        foreach ($this->settings->groupRoles as ['group' => $group, 'role' => $role]) {
            if (in_array($this->comparableName($group), $own, true) || $this->groupHolds($group, $person)) {
                return $role;
            }
        }

        return $this->settings->defaultRole;
    }

    /**
     * An empty password makes a server answer success without checking anything, so it never reaches one.
     */
    private function canBeTried(#[SensitiveParameter] string $password): bool
    {
        return $password !== '' && ! str_contains($password, "\0");
    }

    private function accepts(DirectoryPerson $person, #[SensitiveParameter] string $password): bool
    {
        return $this->ask(function (Connection $connection) use ($person, $password): bool {
            $answer = $connection->run(fn (LdapInterface $ldap) => $ldap->bind($person->dn, $password));
            $this->close();

            if ($answer->failed() && ! in_array($answer->errorCode, self::REFUSALS, true)) {
                throw new RuntimeException("The directory answered a sign in with the code {$answer->errorCode}");
            }

            return $answer->successful();
        });
    }

    /**
     * Asks the group itself, because an entry lists neither nested groups nor always its own ones.
     */
    private function groupHolds(string $group, DirectoryPerson $person): bool
    {
        $dn = $this->escape($person->dn);
        $username = $this->escape($person->username);
        $filter = "(|(member={$dn})(uniqueMember={$dn})(memberUid={$username})(member:".self::NESTED_MEMBER_RULE.":={$dn}))";

        return $this->ask(fn (Connection $connection): array => $connection->query()->setDn($group)->read()->select(['cn'])->query($filter)) !== [];
    }

    /** @return list<DirectoryPerson> */
    private function people(string $condition, int $limit = 0): array
    {
        $filter = $this->settings->userFilter;

        if ($filter !== '' && ! str_starts_with($filter, '(')) {
            $filter = "({$filter})";
        }

        $entries = $this->ask(fn (Connection $connection): array => $connection->query()
            ->select([...$this->settings->attributes(), ...EntryReader::STATE_ATTRIBUTES])
            ->limit($limit)
            ->query("(&{$filter}{$condition})"));

        return array_values(array_filter(array_map($this->entries->read(...), array_filter($entries, is_array(...)))));
    }

    /**
     * @template T
     *
     * @param  Closure(Connection): T  $question
     * @return T
     */
    private function ask(Closure $question): mixed
    {
        try {
            if ($this->connection === null) {
                $connection = $this->connector->open($this->settings);
                $connection->connect();
                $this->connection = $connection;
            }

            return $question($this->connection);
        } catch (Throwable $cause) {
            $this->close();

            throw DirectoryException::because($cause, $this->settings->encryption !== DirectoryEncryption::None);
        }
    }

    private function close(): void
    {
        $this->connection?->disconnect();
        $this->connection = null;
    }

    private function escape(string $value): string
    {
        return ldap_escape($value, '', LDAP_ESCAPE_FILTER);
    }

    private function comparableName(string $dn): string
    {
        return mb_strtolower((string) preg_replace('/\s*([,=])\s*/u', '$1', trim($dn)));
    }
}
