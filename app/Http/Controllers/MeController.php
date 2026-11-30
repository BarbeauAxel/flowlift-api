<?php

namespace App\Http\Controllers;

use App\Actions\Me\ChangePassword;
use App\Actions\Me\CurrentAccount;
use App\Actions\Me\DeleteAccount;
use App\Actions\Me\DeleteAvatar;
use App\Actions\Me\GetProfile;
use App\Actions\Me\GetStats;
use App\Actions\Me\SetAvatar;
use App\Actions\Me\UpdateProfile;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\Me\ChangePasswordRequest;
use App\Http\Requests\Me\DeleteAccountRequest;
use App\Http\Requests\Me\UpdateMeRequest;
use App\Http\Resources\AuthResource;
use App\Http\Resources\MeResource;
use App\OpenApi\ApiOperation;
use App\Support\Json;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Profil de l'utilisateur connecté (groupe /me, tag « Me »), docs/spec/02-me.md.
 */
final class MeController extends Controller
{
    public function __construct(private readonly CurrentAccount $account) {}

    /**
     * Profil de l'utilisateur connecté.
     */
    #[ApiOperation(id: 'GetMe', tag: 'Me', summary: 'Profil de l\'utilisateur connecté.', responses: [200 => 'MeResponse'])]
    public function show(Request $request, GetProfile $profile): MeResource
    {
        return new MeResource($profile->handle($this->account->find($request->user())));
    }

    /**
     * Modifie le pseudo, la date de naissance, l'objectif hebdomadaire ou le fuseau (champs fournis uniquement).
     */
    #[ApiOperation(id: 'UpdateMe', tag: 'Me', summary: 'Modifie le pseudo, la date de naissance, l\'objectif hebdomadaire ou le fuseau (champs fournis uniquement).', body: 'UpdateMeRequest', responses: [200 => 'MeResponse'], errors: [400 => ['invalid_time_zone'], 409 => ['username_taken']])]
    public function update(UpdateMeRequest $request, UpdateProfile $action, GetProfile $profile): MeResource
    {
        $user = $action->handle($this->account->find($request->user()), $request->changes());

        return new MeResource($profile->handle($user));
    }

    /**
     * Change ou définit le mot de passe, révoque toutes les sessions et renvoie de nouveaux jetons.
     */
    #[ApiOperation(id: 'ChangePassword', tag: 'Me', summary: 'Change ou définit le mot de passe, révoque toutes les sessions et renvoie de nouveaux jetons.', body: 'ChangePasswordRequest', responses: [200 => 'AuthResponse'], errors: [401 => ['invalid_credentials']])]
    public function password(ChangePasswordRequest $request, ChangePassword $action): AuthResource
    {
        return new AuthResource($action->handle(
            $this->account->find($request->user()),
            $request->currentPassword(),
            $request->string('newPassword')->toString(),
        ));
    }

    /**
     * Totaux sur les séances terminées (nombre, durée, volume en kg hors échauffement).
     */
    #[ApiOperation(id: 'GetMyStats', tag: 'Me', summary: 'Totaux sur les séances terminées (nombre, durée, volume en kg hors échauffement).', responses: [200 => 'MeStatsResponse'])]
    public function stats(Request $request, GetStats $action): JsonResponse
    {
        $stats = $action->handle($this->account->find($request->user()));

        return response()->json([
            'sessionsCount' => $stats['sessionsCount'],
            'totalDurationSeconds' => $stats['totalDurationSeconds'],
            'totalVolumeKg' => Json::number($stats['totalVolumeKg']),
        ]);
    }

    /**
     * Remplace l'avatar (multipart, champ « file », JPEG/PNG/WebP, 5 Mo maximum ; stocké en WebP 512 px sans
     * métadonnées).
     */
    #[ApiOperation(id: 'SetAvatar', tag: 'Me', summary: 'Remplace l\'avatar (multipart, champ « file », JPEG/PNG/WebP, 5 Mo ; stocké en WebP 512 px sans métadonnées).', body: 'ImageUploadRequest', bodyType: ApiOperation::MULTIPART, responses: [200 => 'AvatarResponse'], errors: [400 => ['unsupported_image_type'], 413 => ['file_too_large']])]
    public function setAvatar(ImageUploadRequest $request, SetAvatar $action): JsonResponse
    {
        return response()->json(['avatarUrl' => $action->handle($this->account->find($request->user()), $request->upload())]);
    }

    /**
     * Supprime l'avatar.
     */
    #[ApiOperation(id: 'DeleteAvatar', tag: 'Me', summary: 'Supprime l\'avatar (204 aussi sans avatar).', responses: [204 => null])]
    public function deleteAvatar(Request $request, DeleteAvatar $action): Response
    {
        $action->handle($this->account->find($request->user()));

        return response()->noContent();
    }

    /**
     * Supprime définitivement le compte. Mot de passe exigé s'il existe ; compte Google seul : l'appli redemande
     * une connexion Google juste avant.
     */
    #[ApiOperation(id: 'DeleteMe', tag: 'Me', summary: 'Supprime définitivement le compte. Mot de passe exigé s\'il existe ; compte Google seul : l\'appli redemande une connexion Google juste avant.', body: 'DeleteAccountRequest', bodyRequired: false, responses: [204 => null], errors: [401 => ['invalid_credentials']])]
    public function destroy(DeleteAccountRequest $request, DeleteAccount $action): Response
    {
        $action->handle($this->account->find($request->user()), $request->password());

        return response()->noContent();
    }
}
