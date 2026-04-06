import { Alert } from '@mui/material'
import InfoOutlinedIcon from '@mui/icons-material/InfoOutlined'

export default function DisclaimerBanner() {
  return (
    <Alert
      severity="info"
      icon={<InfoOutlinedIcon />}
      sx={{
        mt: 3,
        borderRadius: 2,
        backgroundColor: '#e3f2fd',
        '& .MuiAlert-message': { fontWeight: 500 },
      }}
    >
      Ces informations ne remplacent pas l'avis de votre medecin ou pharmacien.
      Consultez un professionnel de sante avant toute modification de traitement.
    </Alert>
  )
}
