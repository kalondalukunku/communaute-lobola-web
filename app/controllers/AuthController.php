<?php
require_once APP_PATH . 'models/Membre.php';
require_once APP_PATH . 'models/Admin.php';
require_once APP_PATH . 'models/Enseignant.php';
require_once APP_PATH . 'models/Tokens.php';
require_once APP_PATH . 'helpers/SendMail.php';

class AuthController extends Controller {

    private $TokensModel;
    private $MembreModel;
    private $AdminModel;
    private $EnseignantModel;
    private $sendEmailModel;

    public function __construct()
    {
        $this->TokensModel = new Tokens();
        $this->MembreModel = new Membre();
        $this->AdminModel = new Admin();
        $this->EnseignantModel = new Enseignant();
        $this->sendEmailModel = new SendMail();
    }

    // public function index() 
    // {
    //     Utils::redirect('/');
    // }

    public function uatvt($membreId) 
    {
        Session::start();
        $tokenId = isset($_GET['tk']) && is_string($_GET['tk']) ? trim($_GET['tk']) : '';
        $Membre = $this->MembreModel->findByMemberId($membreId);
        $tokenDb = $tokenId !== '' ? $this->TokensModel->find($membreId, $tokenId) : false;

        $tokenIsValid = $Membre
            && $tokenDb
            && $tokenDb->token_id === $tokenId
            && $tokenDb->user_id === $membreId
            && $tokenDb->user_type === 'membre'
            && in_array($tokenDb->objectif, ['auth', null], true)
            && $Membre->token === $tokenDb->token
            && $tokenDb->status === ARRAY_STATUS_TOKEN[1]
            && !empty($tokenDb->expired_at)
            && !Utils::isTokenExpired($tokenDb->expired_at);

        if (!$tokenIsValid) {
            Session::setFlash('error', "Lien de définition du mot de passe invalide ou expiré.");
            Utils::redirect('/login');
            return;
        }

        $data = [
            'membre' => $Membre,
            'tokenDb' => $tokenDb,
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_updt_pswd'])) {
            $pswd = trim($_POST['pswd'] ?? '');
            $confirmPswd = trim($_POST['confirm_pswd'] ?? '');

            if ($pswd === '' || $confirmPswd === '') {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('auth/uatvt', $data);
                return;
            }

            if (strlen($pswd) < 8) {
                Session::setFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                $this->view('auth/uatvt', $data);
                return;
            }

            if ($pswd !== $confirmPswd) {
                Session::setFlash('error', 'Les 2 mots de passe ne se correspondent pas.');
                $this->view('auth/uatvt', $data);
                return;
            }

            if (password_verify($pswd, $Membre->pswd)) {
                Session::setFlash('error', 'Le nouveau mot de passe doit être différent de l’ancien.');
                $this->view('auth/uatvt', $data);
                return;
            }

            $database = $this->MembreModel->db;
            $database->beginTransaction();
            try {
                $memberUpdated = $this->MembreModel->update([
                    'status' => ARRAY_STATUS_MEMBER[2],
                    'pswd' => password_hash($pswd, PASSWORD_ARGON2I),
                    'token' => null,
                    'member_id' => $membreId,
                ], 'member_id');
                $tokenUpdated = $this->TokensModel->update([
                    'token_id' => $tokenDb->token_id,
                    'token' => null,
                    'status' => ARRAY_STATUS_TOKEN[0],
                ], 'token_id');

                if (!$memberUpdated || !$tokenUpdated) {
                    throw new RuntimeException('Impossible de finaliser la définition du mot de passe.');
                }

                $database->commit();
            } catch (Throwable $exception) {
                if ($database->inTransaction()) {
                    $database->rollBack();
                }
                error_log('Member password setup failed: ' . $exception->getMessage());
                Session::setFlash('error', "Une erreur est survenue lors de la mise à jour du mot de passe. Veuillez réessayer.");
                $this->view('auth/uatvt', $data);
                return;
            }

            Session::setFlash('success', 'Mot de passe mis à jour avec succès. Vous pouvez maintenant vous connecter.');
            Utils::redirect('../../login');
            return;
        }

        $this->view('auth/uatvt', $data);
    }

    public function uatvtdm($adminId) 
    {
        Session::start();
        $cacheKey = 'user_activation';
        // if (Session::isLogged('user')) Utils::redirect('/');
        if(isset($_GET['tk'])){
            $tokenId = $_GET['tk'];

            $Admin = $this->AdminModel->find($adminId);
            $tokenDb = $this->TokensModel->find($adminId, $tokenId);

            if(!$Admin || !$tokenDb || $tokenDb->token_id !== $tokenId || $tokenDb->user_id !== $adminId || $Admin->token !== $tokenDb->token || $tokenDb->status !== ARRAY_STATUS_TOKEN[1] || Utils::isTokenExpired($tokenDb->expired_at)) 
            {
                Session::setFlash('error', "Lien d'activation invalide ou expiré.");
                Utils::redirect('/login');
            }

            $data = [
                'membre' => $Admin,
            ];

            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_updt_pswd']))
            {
                $pswd = Utils::sanitize(trim($_POST['pswd'] ?? ''));
                $confirm_pswd = Utils::sanitize(trim($_POST['confirm_pswd'] ?? ''));

                if(!$pswd || !$confirm_pswd)
                {
                    Session::setFlash('error', 'Remplissez correctement le formulaire.');
                    $this->view('auth/uatvtdm',  $data);
                    return;
                }

                if(strlen($pswd) < 8)
                {
                    Session::setFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                    $this->view('auth/uatvtdm',  $data);
                    return;
                }

                if($pswd !== $confirm_pswd)
                {
                    Session::setFlash('error', 'Les 2 mots de passe ne se correspondent pas.');
                    $this->view('auth/uatvtdm',  $data);
                    return;
                }

                if(password_verify($pswd, $Admin->pswd))
                {
                    Session::setFlash('error', 'Le nouveau mot de passe doit être différent de l\'ancien.');
                    $this->view('auth/uatvtdm',  $data);
                    return;
                }

                $hashedPassword = password_hash($pswd, PASSWORD_ARGON2I);

                $dataUpdateAdmin = [
                    'pswd'          => $hashedPassword,
                    'token'         => null,
                    'admin_id'      => $adminId
                ];

                $dataUpdateToken = [
                    'token_id'  => $tokenDb->token_id,
                    'token'     => NULL,
                    'status'    => ARRAY_STATUS_TOKEN[0], // utilisé
                ];

                if($this->AdminModel->update($dataUpdateAdmin) && 
                   $this->TokensModel->update($dataUpdateToken))
                {
                    // $MembreLog = $this->AdminModel->find($adminId);
                    // Session::set('membre', $MembreLog);
                    Session::setFlash('success', 'Mot de passe mis à jour avec succès. Vous pouvez maintenant vous connecter.');
                    Utils::redirect('../../admin/login');
                }
                else {
                    Session::setFlash('error', "Une erreur est survenue lors de la mise à jour du mot de passe. Veuillez réessayez plutard.");
                    $this->view('auth/uatvtdm',  $data);
                    return;
                }
            
            }
        } else {
            Session::setFlash('error', "Lien d'activation invalide.");
            Utils::redirect('/');
        }

        $this->view('auth/uatvtdm');
    }

    public function esgnt($enseignantId) 
    {
        Session::start();
        $cacheKey = 'enseignant_activation';
        
        if(isset($_GET['tk'])){
            $tokenId = $_GET['tk'];

            $Enseignant = $this->EnseignantModel->findByEnseignantId($enseignantId);
            $tokenDb = $this->TokensModel->find($enseignantId, $tokenId);

            if(!$Enseignant || !$tokenDb || $tokenDb->token_id !== $tokenId || $tokenDb->user_id !== $enseignantId || $Enseignant->token !== $tokenDb->token || $tokenDb->status !== ARRAY_STATUS_TOKEN[1] || Utils::isTokenExpired($tokenDb->expired_at)) 
            {
                Session::setFlash('error', "Lien d'activation invalide ou expiré.");
                Utils::redirect('/');
            }

            $data = [
                'enseignant' => $Enseignant,
            ];

            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_enseignant_add_pswd']))
            {
                $pswd = Utils::sanitize(trim($_POST['pswd'] ?? ''));
                $confirm_pswd = Utils::sanitize(trim($_POST['confirm_pswd'] ?? ''));

                if(!$pswd || !$confirm_pswd)
                {
                    Session::setFlash('error', 'Remplissez correctement le formulaire.');
                    $this->view('auth/esgnt',  $data);
                    return;
                }

                if(strlen($pswd) < 8)
                {
                    Session::setFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                    $this->view('auth/esgnt',  $data);
                    return;
                }

                if($pswd !== $confirm_pswd)
                {
                    Session::setFlash('error', 'Les 2 mots de passe ne se correspondent pas.');
                    $this->view('auth/esgnt',  $data);
                    return;
                }

                if(password_verify($pswd, $Enseignant->pswd))
                {
                    Session::setFlash('error', 'Le nouveau mot de passe doit être différent de l\'ancien.');
                    $this->view('auth/esgnt',  $data);
                    return;
                }

                $dataUpdateEnseignant = [
                    'status'        => ARRAY_STATUS_ENSEIGNANT[0],
                    'pswd'          => $pswd,
                    'token'         => null,
                    'enseignant_id'     => $enseignantId    
                ];

                $dataUpdateToken = [
                    'token_id'  => $tokenDb->token_id,
                    'token'     => NULL,
                    'status'    => ARRAY_STATUS_TOKEN[0], // utilisé
                ];

                if($this->EnseignantModel->update($dataUpdateEnseignant, 'enseignant_id') && 
                   $this->TokensModel->update($dataUpdateToken, 'token_id'))
                {
                    // $EnseignantLog = $this->EnseignantModel->findByEnseignantId($enseignantId);
                    // Session::set('enseignant', $EnseignantLog);
                    Session::setFlash('success', 'Mot de passe mis à jour avec succès. Vous pouvez maintenant vous connecter.');
                    Utils::redirect('../../enseignant');
                }
                else {
                    Session::setFlash('error', "Une erreur est survenue lors de la mise à jour du mot de passe. Veuillez réessayez plutard.");
                    $this->view('auth/esgnt',  $data);
                    return;
                }
            
            }
        } else {
            Session::setFlash('error', "Lien d'activation invalide.");
            Utils::redirect('/');
        }

        $this->view('auth/esgnt');
    }
}
