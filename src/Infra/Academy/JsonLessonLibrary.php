<?php

declare(strict_types=1);

namespace LeCercle\Infra\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\LessonLibrary;

/**
 * Leçons en fichiers JSON : catalogue.json donne l'ordre ({"lessons": [id…]}),
 * chaque leçon est dans <id>.json. Le premier accès lit tout et vérifie la
 * forme ; les coups ne sont rejoués que pour la leçon demandée par find(), pour
 * que le catalogue reste léger. Une leçon fautive lève une RuntimeException.
 */
final class JsonLessonLibrary implements LessonLibrary
{
    /** @var array<string, Lesson>|null */
    private ?array $lessons = null;

    /** @var array<string, true> leçons déjà rejouées */
    private array $replayed = [];

    public function __construct(private readonly string $directory, private readonly LessonFrames $frames) {}

    public function all(): array
    {
        return array_values($this->load());
    }

    /** La leçon trouvée est rejouée coup par coup, une fois par requête. */
    public function find(string $id): ?Lesson
    {
        $lesson = $this->load()[$id] ?? null;
        if ($lesson !== null && !isset($this->replayed[$id])) {
            try {
                $this->frames->of($lesson);
            } catch (\InvalidArgumentException $e) {
                throw new \RuntimeException("$id.json : " . $e->getMessage(), 0, $e);
            }
            $this->replayed[$id] = true;
        }

        return $lesson;
    }

    /** @return array<string, Lesson> */
    private function load(): array
    {
        if ($this->lessons !== null) {
            return $this->lessons;
        }
        $catalogue = $this->read('catalogue.json');
        $ids = $catalogue['lessons'] ?? null;
        if (!\is_array($ids) || !array_is_list($ids)) {
            throw new \RuntimeException('catalogue.json : liste « lessons » attendue.');
        }
        $lessons = [];
        foreach ($ids as $id) {
            if (!\is_string($id) || preg_match('/\A[a-z0-9-]{1,64}\z/', $id) !== 1) {
                throw new \RuntimeException('catalogue.json : identifiant de leçon invalide.');
            }
            if (isset($lessons[$id])) {
                throw new \RuntimeException("catalogue.json : « $id » figure deux fois.");
            }
            $file = "$id.json";
            try {
                $lesson = Lesson::fromArray($this->read($file));
            } catch (\InvalidArgumentException $e) {
                throw new \RuntimeException("$file : " . $e->getMessage(), 0, $e);
            }
            if ($lesson->id !== $id) {
                throw new \RuntimeException("$file : l'identifiant « {$lesson->id} » ne correspond pas au nom du fichier.");
            }
            $lessons[$id] = $lesson;
        }

        return $this->lessons = $lessons;
    }

    /** @return array<mixed> */
    private function read(string $file): array
    {
        $path = $this->directory . '/' . $file;
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new \RuntimeException("$file : fichier introuvable dans {$this->directory}.");
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException("$file : JSON invalide (" . $e->getMessage() . ').', 0, $e);
        }
        if (!\is_array($data)) {
            throw new \RuntimeException("$file : objet JSON attendu.");
        }

        return $data;
    }
}
