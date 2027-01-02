export type Droit = 'SupAdmin' | 'DAE' | 'DCAP' | 'Admin' | 'Gestionnaire' | 'enseignant' | 'parent';

export interface Devise {
  code: string;
  symbole: string;
  decimales: number;
}

export interface Ecole {
  id: number;
  nom: string;
  type: string;
  statut?: string | null;
  // École entièrement modulaire (ETP) : pas de notes par matière, bulletins ni appels d'épreuve.
  modulaire_seul?: boolean;
  // Fonctions sans objet pour cette école (formation modulaire, École de Santé, hors Mali), refusées par le serveur.
  fonctions_sans_objet?: string[];
  // Billet d'entrée (retards) : l'école a des classes du secondaire général.
  billet_entree?: boolean;
  logo: string | null;
  devise?: Devise;
}

export interface User {
  id: number;
  nom_prenom: string;
  email: string | null;
  telephone: string | null;
  fonction: string | null;
  genre: string | null;
  droit: Droit;
  statut: number;
  photo_url: string;
  theme_preference: string | null;
  locale_preference: string | null;
  permissions: string[];
  // Mot de passe temporaire donné par un Admin : à changer avant tout le reste.
  doit_changer_mdp?: boolean;
  // Fin de validité du mot de passe temporaire (« 18/10/2026 à 14:30 »).
  mdp_temporaire_valable_jusqu_au?: string | null;
  ecole: Ecole | null;
}

export interface AccountChoice {
  id_utilisateur: number;
  id_ecole: number | null;
  nom_ecole: string | null;
  droit: Droit;
  // Prouve au serveur que le mot de passe de ce compte a été vérifié (10 minutes).
  selection_token?: string;
}

export interface LoginSuccess {
  token: string;
  user: User;
  subscription_blocked: boolean;
}

export interface LoginRequiresSchoolSelection {
  requires_school_selection: true;
  accounts: AccountChoice[];
}

export type LoginResponse = LoginSuccess | LoginRequiresSchoolSelection;

export function isLoginSuccess(response: LoginResponse): response is LoginSuccess {
  return 'token' in response;
}

export interface ClasseOfficielle {
  id_classe_officielle: number;
  nom_classe_officielle: string;
  ordre_enseignement: string;
}

export interface Classe {
  id_classe: number;
  nom_classe: string;
  ordreEnseignement: string | null;
  idEcole: number;
  id_filiere: number | null;
  eleves_count?: number;
  classeOfficielle?: ClasseOfficielle | null;
  filiere?: Filiere | null;
  ligneClasses?: LigneClasse[];
  // Jardin : maîtres de la classe (pas de matières).
  maitres?: { id_enseignant: number; nom_prenom_enseignant: string }[];
  [key: string]: unknown;
}

export interface Filiere {
  id_filiere: number;
  nom_filiere: string;
  id_ecole: number;
  actif?: boolean;
  [key: string]: unknown;
}

export interface LigneClasse {
  id_ligneclasse: number;
  id_classe: number;
  id_matiere: number; // Emploi du temps d'une cohorte modulaire : « M{id} » (module), une chaîne à l'exécution
  id_enseignants: number | null;
  coefficient: number;
  matiere?: Matiere;
  enseignant?: Enseignant;
  classe?: Classe;
  [key: string]: unknown;
}

export interface Matiere {
  id_matiere: number;
  nom_matiere: string;
  id_ecole?: number | null;
  ordres?: { ordre_enseignement: string }[];
  [key: string]: unknown;
}

export interface Trimestre {
  id_trimestre: number;
  nom_trimestre?: string;
  [key: string]: unknown;
}

export interface AnneeScolaire {
  id_anneeScolaire: number;
  annee: string;
  date_debut: string;
  date_fin: string;
  [key: string]: unknown;
}

export interface Enseignant {
  id_enseignant: number;
  nom_prenom_enseignant: string;
  email_enseignant: string | null;
  telephone_enseignant: string | null;
  genre_enseignant: string | null;
  matricule: string | null;
  is_deleted?: number;
  [key: string]: unknown;
}

export interface ParentEleve {
  id_parent: number;
  nom_prenom_parent: string;
  email_parent?: string | null;
  telephone_parent?: string | null;
  genre?: string | null;
  eleves_count?: number;
  [key: string]: unknown;
}

export interface Planification {
  id_planification: number;
  id_classe: number;
  id_annee: number;
  motif: string;
  montant_planification: number | string;
  [key: string]: unknown;
}

export interface Eleve {
  id_eleve: number;
  nom_eleve: string;
  prenom_eleve: string;
  matricule: string | null;
  genre_eleve: string | null;
  date_naissance: string | null;
  lieu_naiss: string | null;
  adresse_eleve: string | null;
  cas_social: string | null;
  mode_paiement: string | null;
  statut_paiement: string | null;
  id_classe: number;
  id_annee: number;
  id_matiere_lv2: number | null;
  date_inscription: string | null;
  etat_dossier: number;
  classe?: Classe;
  [key: string]: unknown;
}

export interface ApiNotification {
  id: number;
  type: string;
  title: string;
  message: string;
  link: string | null;
  data: Record<string, unknown> | null;
  read_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}
