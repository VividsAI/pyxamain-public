<?php

namespace App\Extensions\AiVideoPro\System\Support;

class GeminiOmniAudioVoices
{
    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (array $voice) => [
                'value' => $voice['id'],
                'label' => $voice['label'],
            ],
            self::all()
        );
    }

    /**
     * @return array<int, array{id: string, label: string, traits: string, preview_url: string}>
     */
    public static function all(): array
    {
        return array_map(
            fn (array $voice) => [
                ...$voice,
                'preview_url' => self::previewUrl($voice['id']),
            ],
            [
            ['id' => 'achernar', 'label' => 'Achernar', 'traits' => 'female, soft, high pitch'],
            ['id' => 'achird', 'label' => 'Achird', 'traits' => 'male, friendly, mid pitch'],
            ['id' => 'algenib', 'label' => 'Algenib', 'traits' => 'male, raspy, low pitch'],
            ['id' => 'algieba', 'label' => 'Algieba', 'traits' => 'male, easygoing, mid-low pitch'],
            ['id' => 'alnilam', 'label' => 'Alnilam', 'traits' => 'male, steady, mid-low pitch'],
            ['id' => 'aoede', 'label' => 'Aoede', 'traits' => 'female, brisk, mid pitch'],
            ['id' => 'autonoe', 'label' => 'Autonoe', 'traits' => 'female, bright, mid pitch'],
            ['id' => 'callirrhoe', 'label' => 'Callirrhoe', 'traits' => 'female, easygoing, mid pitch'],
            ['id' => 'charon', 'label' => 'Charon', 'traits' => 'male, intellectual, low pitch'],
            ['id' => 'despina', 'label' => 'Despina', 'traits' => 'female, smooth, mid pitch'],
            ['id' => 'enceladus', 'label' => 'Enceladus', 'traits' => 'male, breathy, low pitch'],
            ['id' => 'erinome', 'label' => 'Erinome', 'traits' => 'female, clear, mid pitch'],
            ['id' => 'fenrir', 'label' => 'Fenrir', 'traits' => 'male, lively, younger pitch'],
            ['id' => 'gacrux', 'label' => 'Gacrux', 'traits' => 'female, mature, mid pitch'],
            ['id' => 'iapetus', 'label' => 'Iapetus', 'traits' => 'male, clear, mid-low pitch'],
            ['id' => 'kore', 'label' => 'Kore', 'traits' => 'female, capable, mid pitch'],
            ['id' => 'laomedeia', 'label' => 'Laomedeia', 'traits' => 'female, cheerful, mid-high pitch'],
            ['id' => 'leda', 'label' => 'Leda', 'traits' => 'female, young, mid-high pitch'],
            ['id' => 'orus', 'label' => 'Orus', 'traits' => 'male, steady, mid-low pitch'],
            ['id' => 'puck', 'label' => 'Puck', 'traits' => 'male, cheerful, mid pitch'],
            ['id' => 'pulcherrima', 'label' => 'Pulcherrima', 'traits' => 'genderless, forward, mid-high pitch'],
            ['id' => 'rasalgethi', 'label' => 'Rasalgethi', 'traits' => 'male, intellectual, mid pitch'],
            ['id' => 'sadachbia', 'label' => 'Sadachbia', 'traits' => 'male, vivid, low pitch'],
            ['id' => 'sadaltager', 'label' => 'Sadaltager', 'traits' => 'male, knowledgeable, mid pitch'],
            ['id' => 'schedar', 'label' => 'Schedar', 'traits' => 'male, smooth, mid-low pitch'],
            ['id' => 'sulafat', 'label' => 'Sulafat', 'traits' => 'female, warm, mid pitch'],
            ['id' => 'umbriel', 'label' => 'Umbriel', 'traits' => 'male, smooth, low pitch'],
            ['id' => 'vindemiatrix', 'label' => 'Vindemiatrix', 'traits' => 'female, gentle, mid pitch'],
            ['id' => 'zephyr', 'label' => 'Zephyr', 'traits' => 'female, bright, mid-high pitch'],
            ['id' => 'zubenelgenubi', 'label' => 'Zubenelgenubi', 'traits' => 'male, casual, mid-low pitch'],
            ]
        );
    }

    public static function previewUrl(string $id): string
    {
        // Google Cloud docs use "aoeda" for the Aoede voice sample filename.
        $fileId = $id === 'aoede' ? 'aoeda' : $id;

        return 'https://docs.cloud.google.com/static/text-to-speech/docs/audio/chirp3-hd-' . $fileId . '.wav';
    }

    /**
     * @return array<int, string>
     */
    public static function ids(): array
    {
        return array_column(self::all(), 'id');
    }
}
