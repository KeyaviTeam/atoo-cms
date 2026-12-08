// ---------------------------------------------------------------------------
// atoo-cms : image Docker sur GHCR, puis déploiement sur le VPS.
//
// Branche dev -> environnement dev : la plateforme d'atoo-infra
// (/docker/atoo/dev/platform, profil « cms ») récupère l'image et relance le
// CMS, puis applique les mises à jour (updatedb) et la configuration
// (config/sync). Au premier déploiement la base est vide : ces étapes sont
// sautées jusqu'à l'installation (drush site:install, voir README).
// Les autres branches construisent seulement l'image.
//
// Identifiants Jenkins (mêmes que les autres dépôts) :
//   ghcr-atoo         utilisateur + jeton GitHub (write:packages)
//   atoo-vps-deploy   clé SSH de l'utilisateur deploy du VPS
// ---------------------------------------------------------------------------
pipeline {
    agent any

    environment {
        IMAGE    = 'ghcr.io/keyaviteam/atoo-cms'
        VPS_HOST = '187.7.18.52'
        VPS_USER = 'deploy'
    }

    options {
        timeout(time: 30, unit: 'MINUTES')
        buildDiscarder(logRotator(numToKeepStr: '20'))
        disableConcurrentBuilds()
    }

    // Jenkins n'écoute que sur 127.0.0.1 du VPS : pas de webhook GitHub
    // possible. Il regarde la branche toutes les 5 minutes et lance le job
    // s'il y a un nouveau commit (actif après le premier lancement manuel).
    triggers {
        pollSCM('H/5 * * * *')
    }

    stages {
        stage('Contexte') {
            steps {
                script {
                    env.DEPLOY_ENV = deployEnv()
                    env.IMAGE_TAG  = "${env.DEPLOY_ENV ?: 'ci'}-${env.GIT_COMMIT.take(8)}"
                }
            }
        }

        stage('Image') {
            steps {
                sh 'docker build -t "$IMAGE:$IMAGE_TAG" .'
            }
        }

        stage('Publication') {
            when { expression { env.DEPLOY_ENV } }
            steps {
                withCredentials([usernamePassword(credentialsId: 'ghcr-atoo',
                        usernameVariable: 'REG_USER', passwordVariable: 'REG_PASSWORD')]) {
                    sh '''
                        echo "$REG_PASSWORD" | docker login ghcr.io -u "$REG_USER" --password-stdin
                        docker tag "$IMAGE:$IMAGE_TAG" "$IMAGE:$DEPLOY_ENV"
                        docker push "$IMAGE:$IMAGE_TAG"
                        docker push "$IMAGE:$DEPLOY_ENV"
                    '''
                }
            }
        }

        stage('Déploiement') {
            when { expression { env.DEPLOY_ENV } }
            steps {
                sshagent(credentials: ['atoo-vps-deploy']) {
                    sh '''
                        ssh -o StrictHostKeyChecking=accept-new "$VPS_USER@$VPS_HOST" \
                            "cd /docker/atoo/$DEPLOY_ENV/platform \
                             && docker compose pull cms \
                             && docker compose up -d cms \
                             && if docker compose exec -T -u www-data cms vendor/bin/drush status --field=bootstrap 2>/dev/null | grep -q Successful; then \
                                  docker compose exec -T -u www-data cms vendor/bin/drush updatedb -y \
                                  && docker compose exec -T -u www-data cms vendor/bin/drush config:import -y \
                                  && docker compose exec -T -u www-data cms vendor/bin/drush cache:rebuild; \
                                else \
                                  echo 'CMS pas encore installé : lancer drush site:install puis drush atoo:import (voir README).'; \
                                fi"
                    '''
                }
            }
        }
    }
}

def branchName() {
    return (env.BRANCH_NAME ?: env.GIT_BRANCH ?: '').replaceFirst('^origin/', '')
}

def deployEnv() {
    switch (branchName()) {
        case 'dev':     return 'dev'
        // case 'main':    return 'prod'
        default:        return ''
    }
}
