import { Router } from "express";
import * as statsController from "./stats.controller.js";
import authMiddleware from "../../middlewares/auth.middleware.js";

const router = Router();

router.get("/", statsController.getStats);
router.put("/", authMiddleware.verifyToken, statsController.updateStats);

export default router;
