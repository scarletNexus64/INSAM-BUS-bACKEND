<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InscriptionEtudiantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['nullable', 'string', 'max:255'],
            'telephone' => ['required', 'string', 'max:20', 'unique:users,telephone'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'matricule_insam' => ['required', 'string', 'max:50', 'unique:etudiants,matricule_insam'],
            'ligne_id' => ['nullable', 'integer', 'exists:lignes,id'],
            'arret_id' => [
                'nullable', 'integer',
                // L'arret choisi doit appartenir a la ligne choisie.
                Rule::exists('arrets', 'id')->where(
                    fn ($q) => $this->ligne_id ? $q->where('ligne_id', $this->ligne_id) : $q,
                ),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'arret_id.exists' => 'Le point de ramassage sélectionné n’appartient pas à cette ligne.',
        ];
    }
}
