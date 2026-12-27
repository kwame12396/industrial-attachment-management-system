<?php

declare(strict_types=1);

namespace App\Domain;

final class Options
{
    public const LOCATIONS = ['Gaborone', 'Francistown', 'Maun', 'Palapye', 'Serowe', 'Lobatse', 'Jwaneng', 'Kasane', 'Selebi-Phikwe', 'Mahalapye'];
    public const FIELDS = ['Web Development', 'Mobile Development', 'Data Science', 'Networking', 'Cybersecurity', 'IT Support', 'Database Administration', 'Business Analysis'];
    public const PROGRAMMES = ['Computer Science', 'Computing with Finance', 'Information Technology', 'Information Systems', 'Software Engineering', 'Data Science'];
    public const INDUSTRIES = ['Information Technology', 'Finance and Banking', 'Government', 'Education', 'Health', 'Mining', 'Telecommunications', 'Retail', 'Other'];

    /**
     * @param list<string> $values
     * @return array<string, string>
     */
    public static function map(array $values): array
    {
        return array_combine($values, $values);
    }
}
