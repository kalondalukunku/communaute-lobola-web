<?php

class ReliqueController extends Controller
{
    public function index()
    {
        Auth::requireLogin(['membre','enseignant']);

        $hotelDirectory = BASE_PATH . 'assets' . DIRECTORY_SEPARATOR . 'ressources'
            . DIRECTORY_SEPARATOR . 'hotels' . DIRECTORY_SEPARATOR;
        $hotelVideo = null;
        foreach (['mp4', 'webm', 'ogg'] as $extension) {
            $videos = glob($hotelDirectory . '*.' . $extension);
            if ($videos) {
                $hotelVideo = ASSETS . 'ressources/hotels/' . rawurlencode(basename($videos[0]));
                break;
            }
        }

        $data = [
            'title' => SITE_NAME . ' | Reliques et Objets Cultuels',
            'description' => 'Les reliques et objets cultuels de la tradition spirituelle Kamit.',
            'hotelVideo' => $hotelVideo,
        ];

        $this->view('relique/index', $data);
    }
}
