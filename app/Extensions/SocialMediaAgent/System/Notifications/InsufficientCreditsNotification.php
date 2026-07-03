<?php

namespace App\Extensions\SocialMediaAgent\System\Notifications;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class InsufficientCreditsNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected SocialMediaAgent $agent,
        protected string $message
    ) {}

    public function via(object $notifiable): array
    {
        return ['broadcast'];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->payload());
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(): array
    {
        return [
            'agent_id'   => $this->agent->id,
            'agent_name' => $this->agent->name,
            'message'    => $this->message,
            'action_url' => route('dashboard.user.social-media.agent.show', $this->agent),
            'type'       => 'insufficient_credits',
        ];
    }
}
